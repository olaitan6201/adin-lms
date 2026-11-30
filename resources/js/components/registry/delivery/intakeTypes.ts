import type { DeliveryDeskData } from '@/types/registry/delivery';

export type PortabilitySupportState = 'implemented' | 'planned' | 'absent';

export interface PortabilityRow {
    format: string;
    label: string;
    support: PortabilitySupportState;
    state: string;
    verification: string;
    operation: 'import' | 'export' | 'copy' | null;
    href: string | null;
}

export interface IntakeRoutes {
    page: string;
    offerings: string;
    options: string;
    courses: string;
    intake: string;
    roster: string;
}

export interface IntakeChoices {
    terms: { value: string; label: string; }[];
    modes: string[];
}

/** Desk props the intake surface reads once the desk controller serves them (see finish-B03). */
export type DeliveryIntakeExtras = {
    receipt?: string | null;
    portability?: PortabilityRow[] | null;
    routes: DeliveryDeskData['routes'] & Partial<IntakeRoutes>;
};

export type DeliveryIntakeData = Omit<DeliveryDeskData, 'routes'> & DeliveryIntakeExtras;

/**
 * Intake endpoint URLs. The server props win; the fallbacks mirror the names declared in
 * routes/web/admin-delivery.php so the desk keeps working before that module is mounted.
 */
export function intakeRoutes(routes: DeliveryIntakeExtras['routes']): IntakeRoutes {
    return {
        page: routes.page,
        offerings: routes.offerings,
        options: routes.options ?? `${routes.page}/intake/options`,
        courses: routes.courses ?? `${routes.page}/intake/courses`,
        intake: routes.intake ?? `${routes.page}/intake`,
        roster: routes.roster ?? `${routes.page}/roster`,
    };
}

export function copyStructureUrl(routes: IntakeRoutes, offering: string): string {
    return `${routes.page}/${offering}/copy-structure`;
}

export function copySourcesUrl(routes: IntakeRoutes, offering: string): string {
    return `${routes.page}/${offering}/copy-sources`;
}
