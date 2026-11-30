import type { Infrastructure } from '@/components/operations/infrastructure/InfrastructurePanel';

export type ConnectionPoint = {
    id: string;
    name: string;
    kind: string;
    state: 'configured' | 'not_configured' | 'available' | string;
    detail: string;
};

export type PortabilityFormat = {
    format: string;
    manifest: string;
    support: string;
    validation: string;
};

export type SecurityEventRow = {
    id: string;
    label: string;
    level: 'high' | 'medium' | 'info' | string;
    who: string;
    when: string;
};

export type AuditRow = {
    id: string;
    when: string;
    who: string;
    action: string;
    subject: string;
    detail: string;
};

export type DeskSettings = {
    systemName: string;
    idleMinutes: number;
    uploadLimitBytes: number;
    mfaRequiredForOperator: boolean;
    consentNotice: string;
    consentPurpose: string;
    consentGrants: number;
    consentWithdrawn: number;
    guardianApprovals: number;
    deliveryChannels: string[];
};

export type DeskRoutes = {
    auditExport: string;
    sessions: string;
    privacyDesk: string;
    consentDesk: string;
    exchangeDesk: string;
    operationsHome: string;
    guardianApprovals: string;
};

export type BackupContext = {
    statusFileConfigured: boolean;
    maxAgeHours: number | null;
};

export type PrivacyContext = {
    retentionDays: number | null;
    totalCases: number;
    openCases: number;
};

export type SecurityContext = {
    events: SecurityEventRow[];
    windowCount: number;
    activeSessions: number;
};

export type AuditContext = {
    rows: AuditRow[];
    total: number;
};

export type IntegrationsContext = {
    connections: ConnectionPoint[];
    portability: PortabilityFormat[];
};

export type DeskProps = {
    settings: DeskSettings;
    integrations: IntegrationsContext;
    security: SecurityContext;
    audit: AuditContext;
    infrastructure: Infrastructure;
    backup: BackupContext;
    privacy: PrivacyContext;
    routes: DeskRoutes;
};
