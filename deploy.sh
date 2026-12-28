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

Builds a production release from the current working tree and uploads it to
cPanel over FTP. Run from this checkout on a machine with FTP access.

Optional config file: .env.deploy (gitignored), KEY=value lines:
  FTP_SERVER                   FTP host, e.g. ftp.example.com (required)
  FTP_USERNAME                 Full FTP account username (required)
  FTP_PASSWORD                 FTP password (prompted when missing)
  FTP_SERVER_DIR               Existing directory relative to the FTP login
                               directory, default ./ (FTP login root)
  FTP_SSL_VERIFY               yes or no, default yes (verify the FTPS certificate)
  FTP_SSL_CA                   Optional PEM CA bundle for private/custom FTPS certificates
  FTP_ALLOW_PLAIN              yes or no, default no (explicit unencrypted FTP opt-in)
  FTP_ALLOW_UNVERIFIED_TARGET  yes or no, default no (mirror into non-empty non-LMS dir)

Environment variables override values from .env.deploy.
The remote target must already be the Adin LMS application root (or be empty).
After the upload finishes, run the printed artisan commands from the application
root on the server (cPanel Terminal or cron).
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
      FTP_SERVER|FTP_USERNAME|FTP_PASSWORD|FTP_SERVER_DIR|FTP_SSL_VERIFY|FTP_SSL_CA|FTP_ALLOW_PLAIN|FTP_ALLOW_UNVERIFIED_TARGET)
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

FTP_SERVER="${FTP_SERVER:-}"
FTP_USERNAME="${FTP_USERNAME:-}"
FTP_PASSWORD="${FTP_PASSWORD:-}"
FTP_SERVER_DIR="${FTP_SERVER_DIR:-./}"
FTP_SSL_VERIFY="${FTP_SSL_VERIFY:-yes}"
FTP_SSL_CA="${FTP_SSL_CA:-}"
FTP_ALLOW_PLAIN="${FTP_ALLOW_PLAIN:-no}"
FTP_ALLOW_UNVERIFIED_TARGET="${FTP_ALLOW_UNVERIFIED_TARGET:-no}"

missing=0
for var in FTP_SERVER FTP_USERNAME; do
  if [ -z "${!var:-}" ]; then
    echo "Missing required setting: $var (set it in .env.deploy or environment)" >&2
    missing=1
  fi
done
if [ "$missing" -ne 0 ]; then
  exit 1
fi

if [ -z "$FTP_PASSWORD" ]; then
  if [ -t 0 ]; then
    read -r -s -p "FTP password for $FTP_USERNAME@$FTP_SERVER: " FTP_PASSWORD
    echo
  else
    echo "Missing required setting: FTP_PASSWORD (set it in .env.deploy or environment)" >&2
    exit 1
  fi
fi

for flag_var in FTP_SSL_VERIFY FTP_ALLOW_PLAIN FTP_ALLOW_UNVERIFIED_TARGET; do
  case "${!flag_var}" in
    yes|no) ;;
    *)
      echo "$flag_var must be yes or no" >&2
      exit 1
      ;;
  esac
done
if [ -n "$FTP_SSL_CA" ]; then
  case "$FTP_SSL_CA" in
    /*) ;;
    *) FTP_SSL_CA="$ROOT_DIR/$FTP_SSL_CA" ;;
  esac
  if [ ! -r "$FTP_SSL_CA" ]; then
    echo "FTP_SSL_CA is not readable: $FTP_SSL_CA" >&2
    exit 1
  fi
fi
case "$FTP_SERVER" in
  -*|*[!A-Za-z0-9._:-]*)
    echo "FTP_SERVER contains unsupported characters" >&2
    exit 1
    ;;
esac
case "$FTP_SERVER_DIR" in
  ''|*[!A-Za-z0-9._/-]*|*..*|/*)
    echo "FTP_SERVER_DIR must be a relative path inside the FTP login directory" >&2
    exit 1
    ;;
esac

for cmd in php composer node npm python3 tar mktemp; do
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
echo "Deploy target: $FTP_USERNAME@$FTP_SERVER:$FTP_SERVER_DIR"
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

STAGING_DIR="$(mktemp -d "${TMPDIR:-/tmp}/adin-deploy.XXXXXX")"
cleanup() {
  rm -rf "$STAGING_DIR"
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
if [ -n "$FTP_SSL_CA" ]; then
  case "$FTP_SSL_CA" in
    "$ROOT_DIR"/*)
      ca_rel="${FTP_SSL_CA#"$ROOT_DIR"/}"
      TAR_EXCLUDES+=("--exclude=$ca_rel")
      ;;
  esac
fi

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
echo "Installing npm dependencies and building frontend assets..."
npm ci --no-audit --no-fund
npm run build

for required in artisan vendor/autoload.php public/.htaccess public/build/manifest.json; do
  if [ ! -f "$required" ]; then
    echo "Build verification failed: missing $required" >&2
    exit 1
  fi
done
for forbidden in .env storage database/database.sqlite public/storage; do
  if [ -e "$forbidden" ]; then
    echo "Build verification failed: server-owned path present: $forbidden" >&2
    exit 1
  fi
done
if find . -maxdepth 1 -name '.env.*' -print -quit | grep -q .; then
  echo "Build verification failed: .env file present in release" >&2
  exit 1
fi

export FTP_SERVER FTP_USERNAME FTP_PASSWORD FTP_SERVER_DIR FTP_SSL_VERIFY FTP_SSL_CA FTP_ALLOW_PLAIN FTP_ALLOW_UNVERIFIED_TARGET
echo "Uploading release to cPanel..."
python3 - "$STAGING_DIR" <<'PY'
import datetime
import ftplib
import os
import ssl
import stat
import sys

root = os.path.abspath(sys.argv[1])
host = os.environ["FTP_SERVER"]
user = os.environ["FTP_USERNAME"]
password = os.environ["FTP_PASSWORD"]
base = os.environ["FTP_SERVER_DIR"].strip()
verify = os.environ["FTP_SSL_VERIFY"] == "yes"
ca_file = os.environ.get("FTP_SSL_CA") or None
allow_plain = os.environ["FTP_ALLOW_PLAIN"] == "yes"
allow_unverified = os.environ["FTP_ALLOW_UNVERIFIED_TARGET"] == "yes"

PROTECTED_DIRS = (
    ".git",
    "storage",
    "database/portal",
    "public/storage",
    ".well-known",
    "public/.well-known",
    "cgi-bin",
)
PROTECTED_FILES = (
    "database/database.sqlite",
    "public/hot",
)
PROTECTED_BASENAMES = (
    ".ftpquota",
    ".user.ini",
)


def protected(rel):
    parts = rel.split("/")
    for part in parts:
        if part == ".env" or part.startswith(".env."):
            return True
    if parts[-1] in PROTECTED_BASENAMES:
        return True
    for directory in PROTECTED_DIRS:
        if rel == directory or rel.startswith(directory + "/"):
            return True
    if rel in PROTECTED_FILES:
        return True
    return rel.startswith("database/database.sqlite-")


def connect():
    try:
        context = ssl.create_default_context(cafile=ca_file)
    except (ssl.SSLError, OSError) as exc:
        raise SystemExit(f"Cannot load FTPS CA bundle {ca_file}: {exc}")
    if not verify:
        context.check_hostname = False
        context.verify_mode = ssl.CERT_NONE
    tls_failure = None
    ftp = None
    try:
        ftp = ftplib.FTP_TLS(context=context, timeout=30)
        ftp.connect(host, 21)
        ftp.login(user, password)
        ftp.prot_p()
        ftp.set_pasv(True)
        print(f"Connected to {host} over FTPS.", flush=True)
        return ftp
    except ssl.SSLCertVerificationError as exc:
        raise SystemExit(
            f"FTPS certificate verification failed: {exc}\n"
            "Set FTP_SSL_CA to a PEM bundle containing the certificate authority for this "
            "cPanel host, or connect using the hostname printed on its FTP certificate. "
            "Use FTP_SSL_VERIFY=no only as a last resort for hosts you trust."
        )
    except (ftplib.Error, ssl.SSLError, OSError) as exc:
        tls_failure = exc
        if ftp is not None:
            try:
                ftp.close()
            except OSError:
                pass
    if not allow_plain:
        raise SystemExit(
            f"FTPS connection failed: {tls_failure}\n"
            "Credentials were not sent over an unencrypted channel. If this host does "
            "not support FTPS, set FTP_ALLOW_PLAIN=yes to allow plain FTP (not recommended)."
        )
    try:
        ftp = ftplib.FTP(timeout=30)
        ftp.connect(host, 21)
        ftp.login(user, password)
        ftp.set_pasv(True)
        print(
            f"Warning: FTPS unavailable ({tls_failure}); uploading over plain FTP.",
            file=sys.stderr,
            flush=True,
        )
        return ftp
    except (ftplib.Error, OSError) as exc:
        raise SystemExit(f"FTP connection failed: {exc}")


def enter_base(ftp, base):
    parts = [part for part in base.replace("\\", "/").split("/") if part not in ("", ".")]
    for part in parts:
        try:
            ftp.cwd(part)
        except ftplib.error_perm as exc:
            raise SystemExit(
                f'Cannot enter existing FTP directory "{base}" from the login directory: {exc}'
            )


def parse_modify(value):
    if not value or len(value) < 14:
        return None
    try:
        parsed = datetime.datetime.strptime(value[:14], "%Y%m%d%H%M%S")
    except ValueError:
        return None
    return parsed.replace(tzinfo=datetime.timezone.utc).timestamp()


def parse_list_time(month, day, stamp):
    now = datetime.datetime.now(datetime.timezone.utc)
    try:
        if ":" in stamp:
            parsed = datetime.datetime.strptime(
                f"{now.year} {month} {day} {stamp}", "%Y %b %d %H:%M"
            ).replace(tzinfo=datetime.timezone.utc)
            if parsed.timestamp() > now.timestamp() + 86400:
                parsed = parsed.replace(year=parsed.year - 1)
        else:
            parsed = datetime.datetime.strptime(
                f"{stamp} {month} {day}", "%Y %b %d"
            ).replace(tzinfo=datetime.timezone.utc)
    except ValueError:
        return None
    return parsed.timestamp()


def scan_remote(ftp, path, files, dirs):
    for name, facts in ftp.mlsd(path if path else "."):
        if name in (".", ".."):
            continue
        rel = name if not path else f"{path}/{name}"
        if protected(rel):
            continue
        kind = facts.get("type", "")
        if kind == "dir":
            dirs.add(rel)
            scan_remote(ftp, rel, files, dirs)
        elif kind == "file":
            try:
                size = int(facts.get("size", "-1"))
            except ValueError:
                size = -1
            files[rel] = (size, parse_modify(facts.get("modify", "")))


def scan_remote_list(ftp, path, files, dirs):
    lines = []
    ftp.retrlines(f"LIST {path}" if path else "LIST", lines.append)
    for line in lines:
        parts = line.split(None, 8)
        if len(parts) < 9:
            continue
        perms = parts[0]
        name = parts[8]
        if " -> " in name:
            name = name.split(" -> ", 1)[0]
        if name in (".", ".."):
            continue
        rel = name if not path else f"{path}/{name}"
        if protected(rel):
            continue
        if perms.startswith("d"):
            dirs.add(rel)
            scan_remote_list(ftp, rel, files, dirs)
        elif perms.startswith("-"):
            try:
                size = int(parts[4])
            except ValueError:
                size = -1
            files[rel] = (size, parse_list_time(parts[5], parts[6], parts[7]))


def scan_local():
    files = {}
    dirs = set()
    for dirpath, dirnames, filenames in os.walk(root):
        rel_dir = os.path.relpath(dirpath, root).replace(os.sep, "/")
        if rel_dir == ".":
            rel_dir = ""
        else:
            dirs.add(rel_dir)
        dirnames[:] = [
            name
            for name in sorted(dirnames)
            if not protected(f"{rel_dir}/{name}" if rel_dir else name)
        ]
        for name in sorted(filenames):
            rel = f"{rel_dir}/{name}" if rel_dir else name
            if protected(rel):
                continue
            full = os.path.join(dirpath, name)
            try:
                info = os.lstat(full)
            except OSError:
                continue
            if not stat.S_ISREG(info.st_mode):
                continue
            files[rel] = (full, info.st_size, info.st_mtime)
    return files, dirs


def remote_target_state(remote_files, remote_dirs):
    if not remote_files and not remote_dirs:
        return "empty"
    if {"artisan", "composer.json"}.issubset(remote_files):
        return "app"
    return "unknown"


def sync(ftp):
    print("Scanning remote files...", flush=True)
    remote_files = {}
    remote_dirs = set()
    try:
        scan_remote(ftp, "", remote_files, remote_dirs)
    except ftplib.error_perm:
        remote_files.clear()
        remote_dirs.clear()
        print("MLSD unavailable; retrying with LIST.", flush=True)
        try:
            scan_remote_list(ftp, "", remote_files, remote_dirs)
        except ftplib.error_perm as exc:
            raise SystemExit(f"Remote directory listing failed: {exc}")
    state = remote_target_state(remote_files, remote_dirs)
    if state == "unknown" and not allow_unverified:
        raise SystemExit(
            "Refusing to mirror: remote directory is neither empty nor an Adin LMS "
            "application root (artisan and composer.json were not found). Check "
            "FTP_SERVER_DIR, or set FTP_ALLOW_UNVERIFIED_TARGET=yes to override."
        )
    if state == "unknown":
        print("Warning: mirroring into an unverified remote directory.", flush=True)
    elif state == "empty":
        print("Remote target is empty; initialising release.", flush=True)
    else:
        print("Remote target looks like an existing LMS application root.", flush=True)

    local_files, local_dirs = scan_local()
    stale_files = sorted(set(remote_files) - set(local_files), reverse=True)
    stale_dirs = sorted(
        remote_dirs - local_dirs,
        key=lambda p: (p.count("/"), p),
        reverse=True,
    )
    if stale_files:
        print(f"Remote files scheduled for deletion: {len(stale_files)}", flush=True)
        for rel in stale_files[:10]:
            print(f"  delete {rel}", flush=True)
        if len(stale_files) > 10:
            print(f"  ... and {len(stale_files) - 10} more", flush=True)

    for directory in sorted(local_dirs, key=lambda p: (p.count("/"), p)):
        if directory not in remote_dirs:
            ftp.mkd(directory)
            remote_dirs.add(directory)

    uploaded = 0
    skipped = 0
    for rel in sorted(local_files):
        full, size, mtime = local_files[rel]
        remote = remote_files.get(rel)
        if remote is not None:
            remote_size, remote_mtime = remote
            if remote_size == size and remote_mtime is not None and mtime <= remote_mtime + 2:
                skipped += 1
                continue
        with open(full, "rb") as handle:
            ftp.storbinary(f"STOR {rel}", handle, blocksize=64 * 1024)
        uploaded += 1
        if uploaded % 200 == 0:
            print(f"  uploaded {uploaded} files...", flush=True)

    deleted = 0
    for rel in stale_files:
        ftp.delete(rel)
        deleted += 1
    for directory in stale_dirs:
        try:
            ftp.rmd(directory)
        except ftplib.error_perm:
            pass
    print(
        f"Uploaded {uploaded} files, skipped {skipped} unchanged, deleted {deleted} stale files.",
        flush=True,
    )


ftp = connect()
try:
    enter_base(ftp, base)
    sync(ftp)
finally:
    try:
        ftp.quit()
    except Exception:
        ftp.close()
PY

echo
echo "Deploy upload complete."
echo "Run these from the application root on the server in cPanel Terminal (or cron):"
echo "  php artisan migrate --force --no-interaction"
echo "  php artisan optimize --no-interaction"
echo "  php artisan queue:restart"
