import type { DeliveryDeskData } from '@/types/registry/delivery';

export interface IntakeRoutes {
    page: string;
    offerings: string;
    courses: string;
    lecturers: string;
    intake: string;
    roster: string;
}

/** Choice lists the intake panel offers, served with the desk props so the panel answers on open. */
export interface IntakeChoices {
    terms: { value: string; label: string; }[];
    modes: string[];
    sections: string[];
}

/** Desk props the intake surface reads once the desk controller serves them (see finish-B03). */
export type DeliveryIntakeExtras = {
    receipt?: string | null;
    choices: IntakeChoices;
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
        courses: routes.courses ?? `${routes.page}/intake/courses`,
        lecturers: routes.lecturers ?? `${routes.page}/lecturers`,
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

/**
 * The roster feed sheet for the offering the picker holds. The endpoint is served by the desk and takes
 * the same reference the picker returns; with nothing chosen it hands out the bare header.
 */
export function templateUrl(template: string, offering: string | null): string {
    return offering === null ? template : `${template}?offering=${encodeURIComponent(offering)}`;
}
