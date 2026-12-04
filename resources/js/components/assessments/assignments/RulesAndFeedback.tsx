import { useId } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Card } from '@/components/ui/layout/Card';
import { NativeSelect } from '@/components/ui/native-select';

const RULES = [
    {
        label: 'Accepted formats',
        options: ['PDF, DOCX, XLSX, images', 'PDF only'],
    },
    {
        label: 'Maximum file size',
        options: ['25 MB', '10 MB', '50 MB'],
    },
    {
        label: 'Late submission policy',
        options: ['Not accepted after closing'],
    },
    {
        label: 'Revision after submission',
        options: ['Allowed until the closing date', 'Not allowed'],
    },
    {
        label: 'Individual or group',
        options: ['Individual', 'Group'],
    },
];

const RETURNS = [
    { label: 'Issue a submission receipt on upload', checked: true },
    { label: 'Return the marked script with annotations', checked: true },
    { label: 'Allow a written comment thread on each submission', checked: true },
    { label: 'Allow the student to see the rubric before submitting', checked: false },
];

export function RulesAndFeedback({ latePenalty }: { latePenalty: number }) {
    const prefix = useId();

    return (
        <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
            <Card
                title="Submission rules"
                subtitle="Applied per assignment unless the lecturer overrides them"
            >
                <div className="space-y-3">
                    {RULES.map((rule) => {
                        const options = rule.label === 'Late submission policy' && latePenalty > 0
                            ? [`Accepted, marked with a ${latePenalty}% penalty`, ...rule.options]
                            : rule.options;

                        return (
                            <label
                                key={rule.label}
                                className="grid min-w-0 gap-2 text-[13px] text-ink-600"
                            >
                                {rule.label}
                                <NativeSelect className="w-full" defaultValue={options[0]}>
                                    {options.map((option) => (
                                        <option key={option} value={option}>
                                            {option}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </label>
                        );
                    })}
                </div>
            </Card>
            <Card
                title="Feedback and return"
                subtitle="How marked work reaches the student"
            >
                <div className="space-y-3">
                    {RETURNS.map((item, index) => {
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
