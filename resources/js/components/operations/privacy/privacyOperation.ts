import type { ComponentType } from 'react';

export type OperationChoice = {
    value: string;
    label: string;
};

/**
 * Server-owned targets for the desk. Identifier positions arrive as __NAME__ placeholders that
 * only ever resolve to values returned by a scoped lookup, so nothing a person types becomes a URL.
 */
export type PrivacyRoutes = {
    approvalOptions: string;
    approvals: string;
    caseAdvance: string;
    cases: string;
    execute: string;
    incident: string;
    subjectOptions: string;
};

export type OperationFields = {
    errors: Record<string, string>;
    operations: OperationChoice[];
    routes: PrivacyRoutes;
};

export type Receipt = {
    message: string;
    details?: string;
};

export type PrivacyOperation = {
    heading: string;
    description: string;
    action: string;
    variant: 'outline' | 'destructive';
    Fields: ComponentType<OperationFields>;
    target: (fields: FormData, routes: PrivacyRoutes) => string | null;
    receipt: (data: Record<string, unknown>, fields: FormData) => Receipt;
    notFound?: Record<string, string>;
};

export function chosenReference(fields: FormData, name: string): string {
    return String(fields.get(name) ?? '');
}

export function referenceTarget(template: string, params: Record<string, string>): string {
    return Object.entries(params).reduce(
        (url, [name, value]) => url.replaceAll(`__${name.toUpperCase()}__`, encodeURIComponent(value)),
        template,
    );
}
