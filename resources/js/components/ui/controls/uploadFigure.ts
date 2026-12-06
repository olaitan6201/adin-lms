export type Figure = { src: string; alt: string };

export type FigureHandle = {
    promise: Promise<Figure>;
    cancel: () => void;
};

export const maximumFigureBytes = 2 * 1024 * 1024;
export const figureTypes = ['image/png', 'image/jpeg', 'image/webp'];

const maximumFigureMegabytes = 2;

/** Read the CSRF cookie Laravel keeps in step with the session, the same way the exam autosave does. */
function csrfToken(): string | null {
    const cookie = document.cookie
        .split('; ')
        .find((entry) => entry.startsWith('XSRF-TOKEN='));

    if (cookie === undefined) {
        return null;
    }

    return decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
}

function megabytes(size: number): string {
    return (size / (1024 * 1024)).toFixed(1);
}

/**
 * Say no to a picture the server would refuse, before a file has travelled anywhere.
 *
 * @returns a sentence for the editor's error slot, or null when the file may be sent.
 */
export function figureRejection(file: File): string | null {
    if (!figureTypes.includes(file.type)) {
        return 'That is not a picture we can use. Choose a PNG, JPEG or WebP file.';
    }

    if (file.size > maximumFigureBytes) {
        return `That picture is ${megabytes(file.size)} MB. Choose one under ${maximumFigureMegabytes} MB.`;
    }

    return null;
}

function refusalMessage(status: number, body: string): string {
    const stated = jsonMessage(body);

    if (stated !== null) {
        return stated;
    }

    if (status === 413) {
        return `That picture is over ${maximumFigureMegabytes} MB. Choose a smaller one.`;
    }

    return 'Could not add the picture. Check your connection and try again.';
}

function jsonMessage(body: string): string | null {
    try {
        const parsed: unknown = JSON.parse(body);

        if (typeof parsed === 'object' && parsed !== null && 'message' in parsed) {
            const message = (parsed as { message?: unknown }).message;

            return typeof message === 'string' ? message : null;
        }
    } catch {
        return null;
    }

    return null;
}

/**
 * Send one picture to the desk's figures endpoint and report the progress of the upload.
 *
 * XMLHttpRequest is used on purpose: it is the browser API that exposes upload progress, so a large
 * picture on a slow connection shows movement instead of a silent button.
 */
export function uploadFigure(
    endpoint: string,
    file: File,
    onProgress?: (percent: number) => void,
): FigureHandle {
    const request = new XMLHttpRequest();
    const body = new FormData();
    body.append('figure', file);

    const promise = new Promise<Figure>((resolve, reject) => {
        request.upload.addEventListener('progress', (event) => {
            if (event.lengthComputable && onProgress !== undefined) {
                onProgress(Math.round((event.loaded / event.total) * 100));
            }
        });
        request.addEventListener('load', () => {
            const figure = readFigure(request.responseText);

            if (figure !== null) {
                resolve(figure);
                return;
            }

            reject(new Error(refusalMessage(request.status, request.responseText)));
        });
        request.addEventListener('error', () => {
            reject(new Error('Could not add the picture. Check your connection and try again.'));
        });
        request.addEventListener('abort', () => {
            reject(new Error('cancelled'));
        });
        request.open('POST', endpoint);
        request.setRequestHeader('Accept', 'application/json');
        const token = csrfToken();

        if (token !== null) {
            request.setRequestHeader('X-XSRF-TOKEN', token);
        }

        request.send(body);
    });

    return {
        promise,
        cancel: () => request.abort(),
    };
}

function readFigure(body: string): Figure | null {
    try {
        const parsed: unknown = JSON.parse(body);

        if (typeof parsed !== 'object' || parsed === null) {
            return null;
        }

        const reply = parsed as { src?: unknown; alt?: unknown };

        if (typeof reply.src !== 'string') {
            return null;
        }

        return { src: reply.src, alt: typeof reply.alt === 'string' ? reply.alt : '' };
    } catch {
        return null;
    }
}
