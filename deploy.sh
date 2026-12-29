#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$ROOT_DIR"

ASSUME_YES=0
for arg in "$@"; do
  case "$arg" in
    --yes|-y)
      ASSUME_YES=1
      ;;
    --help|-h)
      cat <<'USAGE'
Usage: ./deploy.sh [--yes]

Builds a production release from the current working tree and pushes the
built application files to cPanel over SSH. Run from this checkout on a
machine with SSH access to the account.

Optional config file: .env.deploy (gitignored), KEY=value lines:
  SSH_HOST                       SSH host, e.g. lms.example.com (required)
  SSH_USER                       SSH account username (required)
  SSH_PORT                       SSH port, default 22
  SSH_KEY                        Private key path, default ~/.ssh/adin_lms_deploy
  SSH_SERVER_DIR                 Existing application directory on the server,
                                 relative to the SSH home directory, default .
  SSH_ALLOW_UNVERIFIED_TARGET    yes or no, default no (allow non-empty non-LMS dir)

Environment variables override values from .env.deploy.
Server-owned paths (.env*, storage/, database/portal/, SQLite DB, public/storage,
public/hot, .well-known, cgi-bin) are never overwritten or deleted.
USAGE
      exit 0
      ;;
    *)
      echo "Unknown argument: $arg (use --help)" >&2
      exit 2
      ;;
  esac
done

load_env_file() {
  local file="$1" line key value
  while IFS= read -r line || [ -n "$line" ]; do
    case "$line" in
      ''|'#'*)
        continue
        ;;
    esac
    case "$line" in
      *=*) ;;
      *)
        echo "Invalid line in $file (expected KEY=value): $line" >&2
        exit 1
        ;;
    esac
    key="${line%%=*}"
    value="${line#*=}"
    value="${value%$'\r'}"
    case "$key" in
      SSH_HOST|SSH_USER|SSH_PORT|SSH_KEY|SSH_SERVER_DIR|SSH_ALLOW_UNVERIFIED_TARGET)
        ;;
      *)
        echo "Unknown or invalid setting in $file: $key" >&2
        exit 1
        ;;
    esac
    case "$value" in
      \"*\"|\'*\')
        value="${value:1:${#value}-2}"
        ;;
    esac
    if [ -z "${!key+x}" ]; then
      printf -v "$key" '%s' "$value"
    fi
  done < "$file"
}

if [ -f "$ROOT_DIR/.env.deploy" ]; then
  load_env_file "$ROOT_DIR/.env.deploy"
fi

SSH_HOST="${SSH_HOST:-}"
SSH_USER="${SSH_USER:-}"
SSH_PORT="${SSH_PORT:-22}"
SSH_KEY="${SSH_KEY:-~/.ssh/adin_lms_deploy}"
SSH_SERVER_DIR="${SSH_SERVER_DIR:-.}"
SSH_ALLOW_UNVERIFIED_TARGET="${SSH_ALLOW_UNVERIFIED_TARGET:-no}"

missing=0
for var in SSH_HOST SSH_USER; do
  if [ -z "${!var:-}" ]; then
    echo "Missing required setting: $var (set it in .env.deploy or environment)" >&2
    missing=1
  fi
done
if [ "$missing" -ne 0 ]; then
  exit 1
fi

case "$SSH_HOST" in
  -*|*[!A-Za-z0-9._:-]*)
    echo "SSH_HOST contains unsupported characters" >&2
    exit 1
    ;;
esac
case "$SSH_USER" in
  -*|*[!A-Za-z0-9._-]*)
    echo "SSH_USER contains unsupported characters" >&2
    exit 1
    ;;
esac
case "$SSH_PORT" in
  ''|*[!0-9]*)
    echo "SSH_PORT must be a number" >&2
    exit 1
    ;;
esac
if [ "$SSH_PORT" -lt 1 ] || [ "$SSH_PORT" -gt 65535 ]; then
  echo "SSH_PORT must be between 1 and 65535" >&2
  exit 1
fi
case "$SSH_SERVER_DIR" in
  ''|-*|*[!A-Za-z0-9._/~-]*|*..*)
    echo "SSH_SERVER_DIR must be a safe path without '..' or shell characters" >&2
    exit 1
    ;;
esac
case "$SSH_ALLOW_UNVERIFIED_TARGET" in
  yes|no) ;;
  *)
    echo "SSH_ALLOW_UNVERIFIED_TARGET must be yes or no" >&2
    exit 1
    ;;
esac

case "$SSH_KEY" in
  "~/"*)
    SSH_KEY="$HOME/${SSH_KEY#\~/}"
    ;;
esac
case "$SSH_KEY" in
  /*) ;;
  *) SSH_KEY="$ROOT_DIR/$SSH_KEY" ;;
esac
if [ ! -r "$SSH_KEY" ]; then
  echo "SSH_KEY is not readable: $SSH_KEY" >&2
  exit 1
fi

for cmd in php composer node pnpm tar mktemp ssh; do
  if ! command -v "$cmd" >/dev/null 2>&1; then
    echo "Missing required command: $cmd" >&2
    exit 1
  fi
done
if ! php -r 'exit(PHP_VERSION_ID >= 80401 ? 0 : 1);'; then
  echo "PHP 8.4.1 or later is required" >&2
  exit 1
fi

REVISION="unknown"
DIRTY_NOTE=""
if git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
  REVISION="$(git rev-parse --short HEAD 2>/dev/null || echo unknown)"
  if [ -n "$(git status --porcelain 2>/dev/null)" ]; then
    DIRTY_NOTE=" (including uncommitted changes)"
  fi
fi
echo "Deploy target: $SSH_USER@$SSH_HOST:$SSH_SERVER_DIR (port $SSH_PORT)"
echo "Source: revision $REVISION$DIRTY_NOTE"

if [ "$ASSUME_YES" -ne 1 ]; then
  if [ -t 0 ]; then
    read -r -p "Deploy now? [y/N] " answer
    case "$answer" in
      y|Y|yes|YES) ;;
      *)
        echo "Aborted."
        exit 1
        ;;
    esac
  else
    echo "Non-interactive run requires --yes" >&2
    exit 1
  fi
fi

WORK_DIR="$(mktemp -d "${TMPDIR:-/tmp}/adin-deploy.XXXXXX")"
STAGING_DIR="$WORK_DIR/release"
mkdir -p "$STAGING_DIR"
cleanup() {
  rm -rf "$WORK_DIR"
}
trap cleanup EXIT

TAR_EXCLUDES=(
  --exclude='.git'
  --exclude='.github'
  --exclude='.agents'
  --exclude='.agent-work'
  --exclude='.claude'
  --exclude='.codex'
  --exclude='.cursor'
  --exclude='.factory'
  --exclude='.qoder'
  --exclude='.zed'
  --exclude='.idea'
  --exclude='.vscode'
  --exclude='.mcp.json'
  --exclude='.env'
  --exclude='.env.*'
  --exclude='AGENTS.md'
  --exclude='CLAUDE.md'
  --exclude='opencode.json'
  --exclude='boost.json'
  --exclude='deploy.sh'
  --exclude='phpunit.xml'
  --exclude='phpunit.xml.dist'
  --exclude='auth.json'
  --exclude='docs'
  --exclude='design-system'
  --exclude='scripts'
  --exclude='node_modules'
  --exclude='tests'
  --exclude='test-results'
  --exclude='vendor'
  --exclude='storage'
  --exclude='bootstrap/cache/*.php'
  --exclude='database/database.sqlite'
  --exclude='database/database.sqlite-*'
  --exclude='database/portal'
  --exclude='public/build'
  --exclude='public/storage'
  --exclude='public/hot'
  --exclude='.phpunit.cache'
  --exclude='.phpactor.json'
  --exclude='.phpunit.result.cache'
  --exclude='playwright*.config.ts'
  --exclude='*.log'
  --exclude='*.sql'
  --exclude='*.sql.gz'
)
case "$SSH_KEY" in
  "$ROOT_DIR"/*)
    ssh_key_rel="${SSH_KEY#"$ROOT_DIR"/}"
    TAR_EXCLUDES+=("--exclude=$ssh_key_rel" "--exclude=${ssh_key_rel}.pub")
    ;;
esac

echo "Copying working tree to a temporary build directory..."
if git rev-parse --is-inside-work-tree >/dev/null 2>&1; then
  while IFS= read -r -d '' file; do
    if [ -e "$file" ]; then
      printf '%s\0' "$file"
    fi
  done < <(git ls-files -z --cached --others --exclude-standard) \
    | tar --null --sort=name "${TAR_EXCLUDES[@]}" -cf - -T - \
    | tar -xf - -C "$STAGING_DIR"
else
  tar --sort=name "${TAR_EXCLUDES[@]}" -cf - . | tar -xf - -C "$STAGING_DIR"
fi

cd "$STAGING_DIR"
echo "Installing production PHP dependencies..."
composer install --no-interaction --no-dev --prefer-dist --optimize-autoloader
echo "Installing pnpm dependencies and building frontend assets..."
pnpm install --frozen-lockfile
pnpm run build
echo "Removing build-only Node dependencies..."
rm -rf "$STAGING_DIR/node_modules"
find "$STAGING_DIR/bootstrap/cache" -maxdepth 1 -type f -name '*.php' -delete

for required in artisan vendor/autoload.php public/.htaccess public/build/manifest.json; do
  if [ ! -f "$required" ]; then
    echo "Build verification failed: missing $required" >&2
    exit 1
  fi
done
for forbidden in .env storage database/database.sqlite database/portal public/storage public/hot .git node_modules; do
  if [ -e "$forbidden" ]; then
    echo "Build verification failed: server-owned or build-only path present: $forbidden" >&2
    exit 1
  fi
done
if find . -maxdepth 1 -name '.env.*' -print -quit | grep -q .; then
  echo "Build verification failed: .env file present in release" >&2
  exit 1
fi

SSH_OPTIONS=(-p "$SSH_PORT" -i "$SSH_KEY" -o IdentitiesOnly=yes -o ConnectTimeout=20)
SSH_TARGET="$SSH_USER@$SSH_HOST"
echo "Connecting to $SSH_HOST over SSH..."
remote_check="if ! cd '$SSH_SERVER_DIR' 2>/dev/null; then
  echo SSH_TARGET_MISSING
  exit 0
fi
echo \"SSH_TARGET_PATH:\$(pwd)\"
if [ -f artisan ] && [ -f composer.json ]; then
  echo SSH_TARGET_STATE:app
elif [ -z \"\$(ls -A 2>/dev/null)\" ]; then
  echo SSH_TARGET_STATE:empty
else
  echo SSH_TARGET_STATE:unknown
fi"
if ! remote_info="$(ssh "${SSH_OPTIONS[@]}" "$SSH_TARGET" "$remote_check")"; then
  echo "SSH connection failed for $SSH_TARGET (port $SSH_PORT)." >&2
  exit 1
fi
if printf '%s\n' "$remote_info" | grep -q '^SSH_TARGET_MISSING$'; then
  echo "Remote directory does not exist on the server: $SSH_SERVER_DIR" >&2
  exit 1
fi
remote_path="$(printf '%s\n' "$remote_info" | sed -n 's/^SSH_TARGET_PATH://p' | head -n 1)"
target_state="$(printf '%s\n' "$remote_info" | sed -n 's/^SSH_TARGET_STATE://p' | head -n 1)"
if [ "$target_state" = "unknown" ] && [ "$SSH_ALLOW_UNVERIFIED_TARGET" != "yes" ]; then
  echo "Refusing to deploy: remote directory is neither empty nor an Adin LMS application root (artisan and composer.json were not found)." >&2
  echo "Check SSH_SERVER_DIR, or set SSH_ALLOW_UNVERIFIED_TARGET=yes to override." >&2
  exit 1
fi
if [ "$target_state" = "unknown" ]; then
  echo "Warning: pushing into an unverified remote directory: ${remote_path:-$SSH_SERVER_DIR}" >&2
elif [ "$target_state" = "empty" ]; then
  echo "Remote target is empty; initialising release at ${remote_path:-$SSH_SERVER_DIR}."
else
  echo "Remote target looks like an existing LMS application root at ${remote_path:-$SSH_SERVER_DIR}."
fi

RSYNC_EXCLUDES=(
  --exclude='.env'
  --exclude='.env.*'
  --exclude='/storage'
  --exclude='/database/portal'
  --exclude='/database/database.sqlite'
  --exclude='/database/database.sqlite-*'
  --exclude='/public/storage'
  --exclude='/public/hot'
  --exclude='/.well-known'
  --exclude='/public/.well-known'
  --exclude='/.ftpquota'
  --exclude='/.user.ini'
  --exclude='/cgi-bin'
  --exclude='/.git'
  --exclude='/node_modules'
  --exclude='/bootstrap/cache/*.php'
)

remote_rsync=0
if command -v rsync >/dev/null 2>&1; then
  if ssh "${SSH_OPTIONS[@]}" "$SSH_TARGET" 'command -v rsync >/dev/null 2>&1'; then
    remote_rsync=1
  fi
fi

if [ "$remote_rsync" -eq 1 ]; then
  printf -v SSH_RSH 'ssh -p %q -i %q -o IdentitiesOnly=yes -o ConnectTimeout=20' "$SSH_PORT" "$SSH_KEY"
  echo "Pushing built files over SSH with rsync..."
  rsync -az --delete --human-readable --info=progress2 \
    -e "$SSH_RSH" \
    "${RSYNC_EXCLUDES[@]}" \
    "$STAGING_DIR/" \
    "$SSH_TARGET:$SSH_SERVER_DIR/"
else
  echo "Remote rsync unavailable; streaming built files over SSH with tar..."
  tar -C "$STAGING_DIR" -czf - . \
    | ssh "${SSH_OPTIONS[@]}" "$SSH_TARGET" "cd '$SSH_SERVER_DIR' && tar -xzf -"
fi

remote_storage_dirs=(
  storage
  storage/framework
  storage/framework/cache
  storage/framework/cache/data
  storage/framework/sessions
  storage/framework/views
  storage/app
  storage/app/private
  storage/app/public
  storage/logs
)
echo "Ensuring Laravel storage directories exist on the server..."
ssh "${SSH_OPTIONS[@]}" "$SSH_TARGET" \
  "cd '$SSH_SERVER_DIR' && mkdir -p ${remote_storage_dirs[*]} && chmod ug+rwX ${remote_storage_dirs[*]}"

echo
echo "Deploy upload complete."
echo "Run these from the application root on the server in cPanel Terminal (or cron):"
echo "  php artisan migrate --force --no-interaction"
echo "  php artisan optimize --no-interaction"
echo "  php artisan queue:restart"
