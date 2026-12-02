import { Icon } from '@/components/icons/Icon';
import { Card } from '@/components/ui/layout/Card';
import { activeFacets, stateLabels, type DeliveryDeskData, type DeliveryRegisterFilters, type DeliveryState } from '@/types/registry/delivery';
import { RosterFeedForm } from './RosterFeedForm';
import type { IntakeRoutes } from './intakeTypes';

type Props = {
    transfer: DeliveryDeskData['transfer'];
    routes: IntakeRoutes;
    /** What the register is showing when the panel opens, so the download is described truthfully. */
    register: { state: DeliveryState | null; total: number; filters: DeliveryRegisterFilters; };
    imported: () => void;
};

/**
 * The desk's file actions in the order Filament presents them: export the records on screen, import a
 * feed, and hand out the blank template the import parses. Each card is named for the record it moves,
 * so the action word belongs to the control and never repeats as a heading. Both endpoints are built by
 * the server, so the export always covers the narrowing the register is showing and the template always
 * matches the header the importer requires.
 */
export function DeliveryTransfer({
    transfer,
    routes,
    register,
    imported,
}: Props) {
    return (
        <div className="space-y-4">
            <Card
                actions={
                    <a
                        className="btn btn-outline btn-sm"
                        href={transfer.export}
                        download
                    >
                        <Icon
                            name="download"
                            className="size-4"
                        />
                        Export
                    </a>
                }
                subtitle={scope(register)}
                title="Offering register"
            >
                <p className="text-[13px] leading-relaxed text-ink-600">
                    One row per offering the register is showing, across every page of it, in the order the
                    table lists them: external reference, course code and title, term, section, mode,
                    instructors, enrolled students, completion and state.
                </p>
            </Card>
            <Card
                actions={
                    <a
                        className="btn btn-outline btn-sm"
                        href={transfer.template}
                        download
                    >
                        <Icon
                            name="download"
                            className="size-4"
                        />
                        Template
                    </a>
                }
                subtitle="Enrolments keyed by the upstream student and offering identifiers"
                title="Registrar roster feed"
            >
                <RosterFeedForm
                    routes={routes}
                    imported={imported}
                />
            </Card>
        </div>
    );
}

/** The rows the download holds, stated from the narrowing the register is showing. */
function scope(register: Props['register']): string {
    const placement = register.state === null
        ? 'in every pipeline state'
        : `narrowed to ${stateLabels[register.state].toLowerCase()}`;
    const facets = activeFacets(register.filters);
    const named = facets === 0 ? '' : ` with ${facets} ${facets === 1 ? 'filter' : 'filters'} applied`;

    return `${register.total} offerings ${placement}${named}`;
}
