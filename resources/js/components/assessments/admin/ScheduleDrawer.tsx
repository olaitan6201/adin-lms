import { Form } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Note } from '@/components/ui/feedback/Note';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Drawer } from '../Drawer';
import { selectionTotal } from '../questions/selectionPoints';
import { ExaminationFields } from './ExaminationFields';
import { useCbtRecord } from './useCbtRecord';
import type { DrawRow } from '@/components/assessments/questions/RandomTopicSlots';
import type { CbtBlueprint, CbtDeskData } from '@/types/assessments/cbtDesk';

export function ScheduleDrawer({
    routes,
    defaults,
    close,
}: {
    routes: CbtDeskData['routes'];
    defaults: CbtDeskData['defaults'];
    close: () => void;
}) {
    const [item, setItem] = useState<ReferenceOption | null>(null);
    const [points, setPoints] = useState<Record<string, string>>({});
    const [draws, setDraws] = useState<DrawRow[]>([]);
    const { data, failed } = useCbtRecord<CbtBlueprint>(item === null ? null : `${routes.blueprint}?item=${item.value}`);
    const total = selectionTotal([...Object.values(points), ...draws.map((row) => row.points)]);
    const balanced = data !== null && total !== null && total === selectionTotal([data.maximum]);

    function chooseItem(option: ReferenceOption | null) {
        setItem(option);
        setPoints({});
        setDraws([]);
    }

    return (
        <Drawer
            title="Schedule examination"
            subtitle="Blueprint, access window and attempt limit"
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
                            href={routes.items}
                            name="item"
                            label="Assessment item"
                            hint="Only examination items without settings are listed."
                            required
                            error={errors.item}
                            onSelect={chooseItem}
                        />
                        {failed ? (
                            <p role="alert">The question banks for this item could not be loaded.</p>
                        ) : item === null ? (
                            <Note amber>
                                Choose the examination item to load its question banks and total marks.
                            </Note>
                        ) : data === null ? (
                            <p role="status">Loading blueprint…</p>
                        ) : (
                            <ExaminationFields
                                key={data.item}
                                blueprint={data}
                                defaults={defaults}
                                points={points}
                                setPoints={setPoints}
                                draws={draws}
                                setDraws={setDraws}
                                total={total}
                                errors={errors}
                            />
                        )}
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={close}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={processing || !balanced}>
                                {processing ? 'Scheduling…' : 'Create examination'}
                            </Button>
                        </div>
                    </FormFeedback>
                )}
            </Form>
        </Drawer>
    );
}