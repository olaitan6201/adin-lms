import { Form } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Note } from '@/components/ui/feedback/Note';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Drawer } from '../Drawer';
import { CopyBankSection } from './CopyBankSection';
import { CopyExaminationSection } from './CopyExaminationSection';
import { ExaminationFields } from './ExaminationFields';
import { ItemSelect } from './ItemSelect';
import { useCbtChoices } from './useCbtChoices';
import { useCbtRecord } from './useCbtRecord';
import { useCopiedSitting } from './useCopiedSitting';
import type { CbtBank, CbtBlueprint, CbtDeskData, CbtExam } from '@/types/assessments/cbtDesk';

type Props = {
    routes: CbtDeskData['routes'];
    defaults: CbtDeskData['defaults'];
    /** Every bank this lecturer holds, so a previous one can be copied into the chosen course. */
    banks: CbtBank[];
    exams: CbtExam[];
    close: () => void;
};

/** The same lookup envelope, narrowed to one course offering by its record id. */
function scoped(href: string, offering: ReferenceOption | null): string | null {
    const id = offering?.record ?? offering?.value;

    return id === undefined ? null : `${href}?offering=${id}`;
}

/** The offering uuid the desk's lookups and copy actions name for the chosen course. */
function offeringId(offering: ReferenceOption | null): string {
    return offering?.record ?? offering?.value ?? '';
}

/**
 * Scheduling a sitting, in the order the choices depend on each other: the course, the examination
 * item of that course, the banks of that course it draws from, then when it runs and how it is ordered.
 */
export function ScheduleDrawer({ routes, defaults, banks, exams, close }: Props) {
    const [offering, setOffering] = useState<ReferenceOption | null>(null);
    const [item, setItem] = useState('');
    const [chosen, setChosen] = useState<ReferenceOption[]>([]);
    const sitting = useCopiedSitting(defaults);
    const items = useCbtChoices(scoped(routes.items, offering));
    const choices = useCbtChoices(scoped(routes.banks, offering));
    const blueprintUrl = item === '' ? null : `${routes.blueprint}?item=${item}`;
    const { data: blueprint, failed } = useCbtRecord<CbtBlueprint>(blueprintUrl);
    const ready = blueprint !== null && chosen.length > 0;

    function chooseOffering(option: ReferenceOption | null) {
        setOffering(option);
        setItem('');
        setChosen([]);
    }

    function chooseItem(value: string) {
        setItem(value);
        setChosen([]);
    }

    return (
        <Drawer
            title="Schedule examination"
            subtitle="Course, item, banks and the sitting itself"
            close={close}
        >
            <Form
                action={routes.examinations}
                method="post"
                className="space-y-4"
                options={{ preserveScroll: true }}
                onSuccess={() => close()}
            >
                {({ processing, errors }) => (
                    <FormFeedback errors={errors}>
                        <SearchableSelect
                            href={routes.offerings}
                            name="offering"
                            label="Course offering"
                            hint="Search by course code or title. The item and the banks below come from the course you choose."
                            required
                            error={errors.offering}
                            onSelect={chooseOffering}
                        />
                        {offering === null ? (
                            <Note amber>
                                Choose the course offering first. Only its unscheduled examination items appear,
                                and only its question banks can be drawn.
                            </Note>
                        ) : (
                            <ItemSelect
                                choices={items.options}
                                status={items.status}
                                value={item}
                                error={errors.item}
                                change={chooseItem}
                                retry={items.reload}
                            />
                        )}
                        {failed && (
                            <p role="alert" className="text-sm text-ink-700">
                                The blueprint of that item could not be loaded. Choose the item again to retry.
                            </p>
                        )}
                        {!failed && item !== '' && blueprint === null && (
                            <p role="status" className="text-sm text-ink-500">
                                Loading the item's banks and marks…
                            </p>
                        )}
                        {blueprint !== null && (
                            <>
                                <ExaminationFields
                                    key={blueprint.item}
                                    blueprint={blueprint}
                                    errors={errors}
                                    choices={choices.options}
                                    status={choices.status}
                                    retry={choices.reload}
                                    onBanks={setChosen}
                                    bounds={sitting.bounds}
                                    onBounds={sitting.onBounds}
                                    settings={sitting.settings}
                                    revision={sitting.revision}
                                />
                                <CopyBankSection
                                    action={routes.copyBank}
                                    offering={offeringId(offering)}
                                    banks={banks}
                                    onCopied={choices.reload}
                                />
                                <CopyExaminationSection
                                    action={routes.copyConfig}
                                    item={item}
                                    exams={exams}
                                    onCopied={sitting.copy}
                                />
                            </>
                        )}
                        {!ready && (
                            <p role="status" className="text-sm text-ink-500">
                                Choose the course, its examination item and at least one question bank to schedule
                                the sitting.
                            </p>
                        )}
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={close}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={processing || !ready}>
                                {processing ? 'Scheduling…' : 'Create examination'}
                            </Button>
                        </div>
                    </FormFeedback>
                )}
            </Form>
        </Drawer>
    );
}
