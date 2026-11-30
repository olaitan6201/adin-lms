import { useState, type ChangeEvent } from 'react';
import { Form } from '@inertiajs/react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { copyStructureUrl, type IntakeRoutes } from './intakeTypes';
import type { DeliveryOffering } from '@/types/registry/delivery';

/**
 * Structure copy the register lists under `Import and export`: both offerings are chosen from the
 * desk register rows, the destination arrives as the bound uuid route parameter and the server
 * answers which pair is admissible through the source_id error bag.
 */
export function StructureCopyForm({
    offerings,
    routes,
}: {
    offerings: DeliveryOffering[];
    routes: IntakeRoutes;
}) {
    const [destination, setDestination] = useState('');

    function pick(event: ChangeEvent<HTMLSelectElement>) {
        setDestination(event.currentTarget.value);
    }

    const sources = offerings.filter((offering) => offering.id !== destination);

    return (
        <Form
            action={destination === '' ? routes.page : copyStructureUrl(routes, destination)}
            method="post"
            options={{ preserveScroll: true }}
            className="space-y-3"
        >
            {({ processing, errors }) => (
                <FormFeedback errors={errors}>
                    <CopySelect
                        label="Destination offering"
                        value={destination}
                        onChange={pick}
                        placeholder="Select an empty offering"
                        options={offerings.map(rowLabel)}
                    />
                    <CopySelect
                        label="Source offering from an earlier term"
                        name="source_id"
                        placeholder="Select a source term"
                        options={sources.map(rowLabel)}
                    />
                    <button
                        className="btn btn-primary"
                        type="submit"
                        disabled={processing || destination === ''}
                    >
                        Copy structure
                    </button>
                    {processing && (
                        <p role="status" className="text-[13px] text-ink-500">
                            Copying…
                        </p>
                    )}
                </FormFeedback>
            )}
        </Form>
    );
}

function CopySelect({
    label,
    value,
    onChange,
    name,
    placeholder,
    options,
}: {
    label: string;
    value?: string;
    onChange?: (event: ChangeEvent<HTMLSelectElement>) => void;
    name?: string;
    placeholder: string;
    options: { id: string; name: string; }[];
}) {
    return (
        <label className="block">
            <span className="label">{label}</span>
            <select
                className="select block w-full"
                name={name}
                value={value}
                onChange={onChange}
                required
            >
                <option value="">{placeholder}</option>
                {options.map((option) => (
                    <option key={option.id} value={option.id}>
                        {option.name}
                    </option>
                ))}
            </select>
        </label>
    );
}

function rowLabel(offering: DeliveryOffering) {
    return {
        id: offering.id,
        name: `${offering.external ?? offering.code ?? 'Offering'} · ${offering.term ?? 'no term'} · ${offering.state}`,
    };
}
