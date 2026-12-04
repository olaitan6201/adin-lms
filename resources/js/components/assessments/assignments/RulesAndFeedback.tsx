import { useId } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Card } from '@/components/ui/layout/Card';
import { NativeSelect } from '@/components/ui/native-select';
import type { AssignmentDefaults } from '@/types/assessments/assignments';

function returnValues(defaults: AssignmentDefaults): { label: string; checked: boolean }[] {
    return [
        { label: 'Issue a submission receipt on upload', checked: defaults.issueReceipt },
        { label: 'Return the marked script with annotations', checked: defaults.returnMarkedScript },
        { label: 'Allow a written comment thread on each submission', checked: defaults.allowCommentThread },
        {
            label: 'Allow the student to see the rubric before submitting',
            checked: defaults.showRubricBeforeSubmission,
        },
    ];
}

function trimmed(value: number): string {
    return String(Number(value.toFixed(2)));
}

function sizeLabel(bytes: number): string {
    if (bytes >= 1048576) {
        return `${trimmed(bytes / 1048576)} MB`;
    }

    return `${trimmed(bytes / 1024)} KB`;
}

function ruleValues(defaults: AssignmentDefaults): { label: string; value: string }[] {
    return [
        {
            label: 'Accepted formats',
            value: defaults.formats.map((format) => format.toUpperCase()).join(', '),
        },
        {
            label: 'Maximum file size',
            value: sizeLabel(defaults.maxBytes),
        },
        {
            label: 'Late submission policy',
            value: defaults.latePenalty > 0
                ? `Accepted, marked with a ${defaults.latePenalty}% penalty`
                : 'Not accepted after closing',
        },
        {
            label: 'Revision after submission',
            value: defaults.editable ? 'Allowed until the closing date' : 'Not allowed',
        },
        {
            label: 'Individual or group',
            value: defaults.groupWork ? 'Group' : 'Individual',
        },
    ];
}

export function RulesAndFeedback({ defaults }: { defaults: AssignmentDefaults }) {
    const prefix = useId();

    return (
        <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
            <Card
                title="Submission rules"
                subtitle="Applied per assignment unless the lecturer overrides them"
            >
                <div className="space-y-3">
                    {ruleValues(defaults).map((rule) => (
                        <label
                            key={rule.label}
                            className="grid min-w-0 gap-2 text-[13px] text-ink-600"
                        >
                            {rule.label}
                            <NativeSelect className="w-full" defaultValue={rule.value}>
                                <option value={rule.value}>{rule.value}</option>
                            </NativeSelect>
                        </label>
                    ))}
                </div>
            </Card>
            <Card
                title="Feedback and return"
                subtitle="How marked work reaches the student"
            >
                <div className="space-y-3">
                    {returnValues(defaults).map((item, index) => {
                        const id = `${prefix}-return-${index}`;

                        return (
                            <div
                                key={item.label}
                                className="flex items-start gap-2.5 rounded-lg border border-ink-100 p-3"
                            >
                                <Checkbox
                                    id={id}
                                    className="mt-0.5"
                                    defaultChecked={item.checked}
                                />
                                <label htmlFor={id} className="text-[13px] text-ink-700">
                                    {item.label}
                                </label>
                            </div>
                        );
                    })}
                </div>
            </Card>
        </div>
    );
}
