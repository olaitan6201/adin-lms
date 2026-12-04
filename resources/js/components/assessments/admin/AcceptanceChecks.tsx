import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

type Props = {
    allowLate: boolean;
    groupWork: boolean;
    editable: boolean;
};

const FLAGS = [
    { name: 'allow_late', label: 'Allow late submissions until close' },
    { name: 'group_work', label: 'Group work' },
    { name: 'editable', label: 'Accept revisions' },
] as const;

/** The three submission permissions an assignment setup records. */
export function AcceptanceChecks({ allowLate, groupWork, editable }: Props) {
    const checked = { allow_late: allowLate, group_work: groupWork, editable };

    return (
        <>
            {FLAGS.map((flag) => (
                <Label key={flag.name} className="flex items-center gap-3 leading-normal">
                    <Checkbox name={flag.name} value="1" defaultChecked={checked[flag.name]} />
                    {flag.label}
                </Label>
            ))}
        </>
    );
}
