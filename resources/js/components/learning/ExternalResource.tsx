import { Button } from '@/components/ui/button';
import { useState } from 'react';

function playerUrl(href: string): string | null {
    let url: URL;
    try {
        url = new URL(href);
    } catch {
        return null;
    }

    if (url.protocol !== 'https:') {
        return null;
    }

    const video =
        url.hostname === 'youtu.be'
            ? url.pathname.slice(1)
            : ['www.youtube.com', 'youtube.com'].includes(url.hostname) && url.pathname === '/watch'
              ? url.searchParams.get('v')
              : null;
    if (video && /^[A-Za-z0-9_-]{11}$/.test(video)) {
        return `https://www.youtube-nocookie.com/embed/${video}`;
    }

    if (['vimeo.com', 'www.vimeo.com'].includes(url.hostname) && /^\/\d+$/.test(url.pathname)) {
        return `https://player.vimeo.com/video${url.pathname}`;
    }

    return null;
}

interface ExternalResourceProps {
    href: string;
    title: string;
}

/**
 * The lecturer's own link to a video or reading that lives outside the platform.
 *
 * The anchor is deliberately not gated by the download setting: it points at a page the lecturer chose and
 * that anyone with the address can open, so hiding it would conceal a link the browser already holds rather
 * than protect a file the institution serves. The stream-only rule applies to the course's own recordings.
 */
export function ExternalResource({ href, title }: ExternalResourceProps) {
    const [playing, setPlaying] = useState(false);
    const player = playerUrl(href);
    return (
        <div className="space-y-2">
            <a className="underline" href={href} rel="noreferrer">
                Open {title}
            </a>
            {player && (
                <div className="grid aspect-video w-full place-items-center">
                    {playing ? (
                        <iframe
                            className="h-full w-full"
                            title={title}
                            src={player}
                            referrerPolicy="strict-origin-when-cross-origin"
                            allowFullScreen
                        />
                    ) : (
                        <Button variant="outline" type="button" onClick={() => setPlaying(true)}>
                            Load external video
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}
