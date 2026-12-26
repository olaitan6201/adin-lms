import { Form } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { localValue, type ExamWindowBounds } from '@/components/assessments/exams/localClock';
import type { SittingSettings } from '@/components/assessments/exams/ExamWindowControls';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Drawer } from '../Drawer';
import { ExaminationFields } from './ExaminationFields';
import { paperGuidance } from './paperGuidance';
import { SittingSubject } from './SittingSubject';
import {
    assignsTooMuch,
    assignedMarks,
    carriedRows,
    unmarkedRows,
    usePaperRows,
} from './usePaperRows';
import { paperQuestionsHref, usePaperQuestions } from './usePaperQuestions';
import { useCbtChoices } from './useCbtChoices';
import { useCbtRecord } from './useCbtRecord';
import type { CbtDeskData } from '@/types/assessments/cbtDesk';
import type { CbtBlueprint } from '@/types/assessments/cbtBank';

type Props = {
    routes: CbtDeskData['routes'];
    defaults: CbtDeskData['defaults'];
    close: () => void;
};

/** The same lookup envelope, narrowed to one course offering by its record id. */
function scoped(href: string, offering: ReferenceOption | null): string | null {
    const id = offering?.record ?? offering?.value;

    return id === undefined ? null : `${href}?offering=${id}`;
}

/** The offering uuid the desk's lookups name for the chosen course. */
function offeringId(offering: ReferenceOption | null): string {
    return offering?.record ?? offering?.value ?? '';
}

/**
 * Scheduling a sitting, in the order the choices depend on each other: the course, its examination item,
 * the banks the paper is chosen out of, the questions and marks on that paper, the total it can reach,
 * then when it runs and how it is ordered. Nothing is drawn without being named here.
 */
export function ScheduleDrawer({ routes, defaults, close }: Props) {
    const [offering, setOffering] = useState<ReferenceOption | null>(null);
    const [item, setItem] = useState('');
    const [chosen, setChosen] = useState<ReferenceOption[]>([]);
    const [seeded, setSeeded] = useState<string | null>(null);
    const [bounds, setBounds] = useState<ExamWindowBounds>(() => ({
        opens: localValue(defaults.opensAt),
        closes: localValue(defaults.closesAt),
    }));
    const settings: SittingSettings = {
        durationSeconds: defaults.durationSeconds,
        shuffleChoices: false,
        shuffleQuestions: false,
    };
    const draft = usePaperRows();
    const items = useCbtChoices(scoped(routes.items, offering));
    const choices = useCbtChoices(scoped(routes.banks, offering));
    const blueprintUrl = item === '' ? null : `${routes.blueprint}?item=${item}`;
    const { data: blueprint, failed } = useCbtRecord<CbtBlueprint>(blueprintUrl);
    const banks = chosen.map((bank) => bank.value);
    const paper = usePaperQuestions(paperQuestionsHref(routes.paper, offeringId(offering), banks));
    const listed = paper.status === 'ready';
    const rows = carriedRows(draft.rows, paper.questions, banks, listed);
    const obtainable = seeded ?? blueprint?.maximum ?? '';
    const over = assignsTooMuch(rows, obtainable);
    const missing = unmarkedRows(rows);
    const ready = item !== '' && banks.length > 0 && rows.length > 0 && missing === 0 && !over;

    function chooseOffering(option: ReferenceOption | null) {
        setOffering(option);
        setItem('');
        setChosen([]);
        draft.clear();
        setSeeded(null);
    }

    function chooseItem(value: string) {
        setItem(value);
        setChosen([]);
        draft.clear();
        setSeeded(null);
    }

    return (
        <Drawer
            title="Schedule examination"
            subtitle="Course, item, paper, marks and the sitting itself"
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
                        <SittingSubject
                            offerings={routes.offerings}
                            choices={items.options}
                            itemStatus={items.status}
                            item={item}
                            errors={errors}
                            showingItems={offering !== null}
                            blueprintFailed={failed}
                            blueprintLoading={item !== '' && blueprint === null}
                            chooseOffering={chooseOffering}
                            changeItem={chooseItem}
                            retryItems={items.reload}
                        />
                        {blueprint !== null && (
                            <ExaminationFields
                                key={blueprint.item}
                                blueprint={blueprint}
                                errors={errors}
                                choices={choices.options}
                                bankStatus={choices.status}
                                retryBanks={choices.reload}
                                onBanks={setChosen}
                                chosen={chosen}
                                paper={{
                                    status: paper.status,
                                    palette: paper.questions,
                                    truncated: paper.truncated,
                                    rows,
                                    assigned: assignedMarks(rows),
                                    over,
                                    mark: draft.mark,
                                    toggle: draft.toggle,
                                    retry: paper.reload,
                                }}
                                obtainable={obtainable}
                                onObtainable={setSeeded}
                                bounds={bounds}
                                onBounds={setBounds}
                                settings={settings}
                            />
                        )}
                        {!ready && (
                            <p role="status" className="text-sm text-ink-500">
                                {paperGuidance({
                                    hasOffering: offering !== null,
                                    hasItem: item !== '',
                                    banks: banks.length,
                                    questions: rows.length,
                                    unmarked: missing,
                                    over,
                                })}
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
