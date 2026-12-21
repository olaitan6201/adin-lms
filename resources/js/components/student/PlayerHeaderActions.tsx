import { Action } from '@/components/ui/controls/Action';

export function PlayerHeaderActions({
    questionHref,
    integrationHref,
    course,
}: {
    questionHref: string | null;
    integrationHref: string | null;
    course: string;
}) {
    return (
        <>
            {questionHref !== null && (
                <Action icon="chat" href={questionHref}>
                    Ask a question
                </Action>
            )}
            {integrationHref !== null && (
                <Action icon="library" href={integrationHref}>
                    Library and tools
                </Action>
            )}
            <Action icon="list" href={course}>
                Course outline
            </Action>
        </>
    );
}
