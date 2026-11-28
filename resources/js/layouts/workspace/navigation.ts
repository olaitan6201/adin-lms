const modules = {
    overview: ['Dashboard', 'dashboard'],
    curriculum: ['Curriculum catalogue', 'layers'],
    delivery: ['Course delivery', 'book'],
    content: ['Content library', 'document'],
    course: ['Course overview', 'graduation'],
    classroom: ['Live classroom', 'video'],
    assignments: ['Assignments', 'clipboard'],
    cbt: ['CBT examinations', 'timer'],
    gradebook: ['Gradebook', 'chart'],
    attendance: ['Attendance', 'calendarCheck'],
    communication: ['Communication', 'chat'],
    calendar: ['Calendar', 'calendar'],
    reports: ['Reports and analytics', 'trend'],
    qa: ['QA and compliance', 'target'],
    administration: ['Administration', 'settings'],
    courses: ['My courses', 'book'],
    exam: ['Exam hall', 'timer'],
    results: ['Results', 'award'],
    downloads: ['Offline downloads', 'download'],
    progress: ['Approved progress', 'award'],
    'settings/notifications': ['Notification settings', 'bell'],
} as const;

type ModuleKey = keyof typeof modules;
export type RoleKey = 'admin' | 'lecturer' | 'student' | 'guardian';
type Role = {
    label: string;
    short: string;
    home: ModuleKey;
    groups: Record<string, ModuleKey[]>
};
const personal: ModuleKey[] = ['settings/notifications'];
const engagement: ModuleKey[] = ['communication', 'calendar', 'reports'];
const adminEngagement: ModuleKey[] = ['reports'];
const assessment: ModuleKey[] = ['assignments', 'cbt', 'gradebook', 'attendance'];
const adminAssessment: ModuleKey[] = ['assignments', 'cbt', 'gradebook'];

export const roles: Record<RoleKey, Role> = {
    admin: {
        label: 'Super Admin',
        short: 'ICT',
        home: 'reports',
        groups: {
            Academic: ['curriculum', 'delivery'],
            Content: ['content', 'course'],
            Assessment: adminAssessment,
            Engagement: adminEngagement,
            System: ['qa', 'administration'],
            Personal: personal,
        },
    },
    lecturer: {
        label: 'Lecturer',
        short: 'LECT',
        home: 'overview',
        groups: {
            Overview: ['overview'],
            Teaching: ['courses', 'course'],
            Assessment: assessment,
            Engagement: engagement,
            Personal: personal,
        },
    },
    student: {
        label: 'Student',
        short: 'STU',
        home: 'overview',
        groups: {
            Overview: ['overview'],
            Learning: ['courses', 'course', 'downloads'],
            Assessment: ['assignments', 'exam', 'results'],
            Engagement: ['communication', 'calendar'],
            Personal: personal,
        },
    },
    guardian: {
        label: 'Guardian',
        short: 'GUARD',
        home: 'progress',
        groups: { Learning: ['progress'], Personal: personal },
    },
};

export function groupsFor(role: RoleKey) {
    const groups = Object.entries(roles[role].groups);

    return groups.map(([group, items]) => ({
        group,
        links: items.map(module => {
            const [name, icon] = modules[module];
            const title =
                module === 'course' && role !== 'admin'
                    ? role === 'student'
                        ? 'Course player'
                        : 'Course workspace'
                    : name;
            const label =
                role === 'lecturer' && module === 'assignments'
                    ? 'Assignments and marking'
                    : role === 'lecturer' && module === 'reports'
                      ? 'Reports'
                      : title;
            return {
                key: `${role}/${module}`,
                label,
                title,
                icon: module === 'course' && role !== 'admin' ? 'layers' : icon,
            };
        }),
    }));
}

export const roleKeys = Object.keys(roles) as RoleKey[];
export const entries = roleKeys.flatMap(role => {
    const groups = groupsFor(role);

    return groups.flatMap(group => group.links.map(link => ({ ...link, role })));
});
