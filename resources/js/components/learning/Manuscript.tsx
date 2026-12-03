import { Fragment, type ReactNode } from 'react';
import { manuscriptBlocks, resourceId } from './manuscriptBlocks';

function inline(text: string) {
    return text
        .split(/(\[[^\]\n]+\]\([^\s)]+\)|~~[^~\n]+~~|`[^`\n]+`|\*\*[^*\n]+\*\*|\*[^*\n]+\*)/g)
        .map((part, index) => {
            const link =
                /^\[([^\]]+)\]\((https:\/\/[^\s)]+|\/courses\/[a-f0-9-]+\/assessments(?:#item-[a-f0-9-]+)?)\)$/.exec(part);
            if (link) {
                return (
                    <a className="underline" key={index} href={link[2]}>
                        {link[1]}
                    </a>
                );
            }

            const bold = /^\*\*([^*\n]+)\*\*$/.exec(part);
            if (bold) {
                return <strong key={index}>{bold[1]}</strong>;
            }

            const italic = /^\*([^*\n]+)\*$/.exec(part);
            if (italic) {
                return <em key={index}>{italic[1]}</em>;
            }

            const strike = /^~~([^~\n]+)~~$/.exec(part);
            if (strike) {
                return <del key={index}>{strike[1]}</del>;
            }

            const code = /^`([^`\n]+)`$/.exec(part);
            if (code) {
                return (
                    <code key={index} className="rounded bg-ink-100 px-1 py-0.5 font-mono text-[0.85em]">
                        {code[1]}
                    </code>
                );
            }

            return part;
        });
}

type ManuscriptProps = {
    text?: string | null;
    resource?: (id: string) => ReactNode;
};

export function Manuscript({ text, resource }: ManuscriptProps) {
    const blocks = manuscriptBlocks(text);
    return (
        <div className="space-y-4 leading-relaxed">
            {blocks.map((block, i) => {
                const lines = block.split('\n');
                const media = resourceId(block);
                if (media)
                    return <Fragment key={i}>{resource ? resource(media) : 'Linked learning resource'}</Fragment>;

                if (block.startsWith('## '))
                    return (
                        <div key={i}>
                            <h3 className="text-lg font-semibold">{lines[0].slice(3)}</h3>
                            {lines.length > 1 && (
                                <p className="whitespace-pre-line">{inline(lines.slice(1).join('\n'))}</p>
                            )}
                        </div>
                    );

                if (lines.every((line) => line.startsWith('- ')))
                    return (
                        <ul key={i} className="list-disc pl-6">
                            {lines.map((line, n) => (
                                <li key={n}>{inline(line.slice(2))}</li>
                            ))}
                        </ul>
                    );

                if (lines.every((line) => /^\d+\.\s/.test(line)))
                    return (
                        <ol key={i} className="list-decimal pl-6">
                            {lines.map((line, n) => (
                                <li key={n}>{inline(line.replace(/^\d+\.\s/, ''))}</li>
                            ))}
                        </ol>
                    );

                if (lines.every((line) => line.startsWith('> ')))
                    return (
                        <blockquote
                            key={i}
                            className="border-l-2 border-ink-200 pl-4 italic text-ink-600"
                        >
                            <p className="whitespace-pre-line">
                                {inline(lines.map((line) => line.slice(2)).join('\n'))}
                            </p>
                        </blockquote>
                    );

                return (
                    <p key={i} className="whitespace-pre-line">
                        {inline(block)}
                    </p>
                );
            })}
        </div>
    );
}
