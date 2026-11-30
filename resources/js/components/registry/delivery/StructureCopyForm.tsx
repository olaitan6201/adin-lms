import { useState, type ChangeEvent } from 'react';
import { Form } from '@inertiajs/react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { copySourcesUrl, copyStructureUrl, type IntakeRoutes } from './intakeTypes';
import type { DeliveryOffering } from '@/types/registry/delivery';

/**
 * Structure copy the register lists under `Import and export`: the destination is chosen from the
 * desk register rows, the source by search over the server-scoped earlier terms of the same course
 * (the bound uuid route parameter names the destination), and the server revalidates the pair.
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
                    {destination === '' ? (
                        <p className="text-[13px] text-ink-500">
                            Choose a destination to search the earlier terms it can copy from.
                        </p>
                    ) : (
                        <SearchableSelect
                            key={destination}
                            href={copySourcesUrl(routes, destination)}
                            name="source_id"
                            label="Source offering from an earlier term"
                            hint="Search the other terms of the same course"
                            required
                        />
                    )}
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
