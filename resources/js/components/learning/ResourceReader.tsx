import { CourseDisclosure } from '@/components/learning/CourseDisclosure';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import type { MouseEvent } from 'react';
import type { Media, Material } from './contracts';
import { ExternalResource } from './ExternalResource';
import { Manuscript } from './Manuscript';
import { ResourceForm } from './ResourceForm';

type ResourceReaderProps = {
    material: Material;
    action?: string;
};

type StreamedMediaProps = {
    media: Media;
    caption: string | null;
    title: string;
};

/** The menu a media element opens is full of "Save video as" entries, so it is not offered at all. */
function refuseMenu(event: MouseEvent<HTMLAudioElement | HTMLVideoElement>) {
    event.preventDefault();
}

/**
 * The lecture's own recording. It streams from a signed source, so the player is given no download button,
 * no picture-in-picture, no cast control and no right-click menu, and the download affordance below it is
 * absent because the server never sends a download href for audio or video.
 *
 * What this cannot do is stop a person recording their own screen, and no browser control can. The rule
 * here is that the file itself is never handed out.
 */
function StreamedMedia({ media, caption, title }: StreamedMediaProps) {
    const sources = (
        <>
            <source src={media.src} type={media.type} />
            {caption !== null && (
                <track
                    kind="captions"
                    label="English"
                    srcLang="en"
                    src={caption}
                    default
                />
            )}
        </>
    );

    if (media.type.startsWith('audio/')) {
        return (
            <audio
                aria-label={title}
                className="max-w-full"
                controls
                controlsList="nodownload"
                onContextMenu={refuseMenu}
                preload="metadata"
            >
                {sources}
            </audio>
        );
    }

    return (
        <video
            aria-label={title}
            className="max-w-full"
            controls
            controlsList="nodownload"
            disablePictureInPicture
            disableRemotePlayback
            onContextMenu={refuseMenu}
            preload="metadata"
        >
            {sources}
        </video>
    );
}

export function ResourceReader({ material, action }: ResourceReaderProps) {
    return (
        <article id={`resource-${material.id}`} className="my-4">
            <Card>
                <CardHeader>
                    <h3 className="font-semibold">{material.title}</h3>
                </CardHeader>
                <CardContent className="grid gap-4">
                    {material.versions.map((v) => (
                        <div key={v.revision} className="space-y-2">
                            <small>
                                Revision {v.revision}
                                {v.author && ` · ${v.author}`}
                            </small>
                            {v.body && <Manuscript text={v.body} />}
                            {v.image && (
                                <img
                                    loading="lazy"
                                    className="max-w-full"
                                    src={v.image}
                                    alt={material.title}
                                />
                            )}
                            {v.media && (
                                <StreamedMedia
                                    media={v.media}
                                    caption={v.caption}
                                    title={material.title}
                                />
                            )}
                            {v.external_url && <ExternalResource href={v.external_url} title={material.title} />}
                            {v.transcript && (
                                <CourseDisclosure label="Read transcript">
                                    <p className="whitespace-pre-wrap">{v.transcript}</p>
                                </CourseDisclosure>
                            )}
                            {v.caption && (
                                <a href={v.caption} className="block underline">
                                    Read timestamped captions
                                </a>
                            )}
                            {v.download && (
                                <a className="underline" href={v.download} download>
                                    Download {material.title} (revision {v.revision})
                                </a>
                            )}
                        </div>
                    ))}
                    {action && <ResourceForm action={action} item={material} />}
                </CardContent>
            </Card>
        </article>
    );
}
