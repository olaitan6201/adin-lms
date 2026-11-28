import type { Learner, RosterLearner, Session } from '@/types/assessments/attendance';

// Illustrative records for the local assessment workspace.
export const attendanceSessions: Session[] = [
    {
        id: 'at-1', course: 'ACC302', title: 'Week 3: journals and ledgers', date: '12 Nov 2026',
        time: '09:00 - 10:30', present: 61, absent: 5, excused: 2, state: 'closed', method: 'Manual + QR',
    },
    {
        id: 'at-2', course: 'ENG210', title: 'Week 3: voice and tone', date: '12 Nov 2026',
        time: '14:00 - 16:00', present: 70, absent: 9, excused: 3, state: 'closed', method: 'QR',
    },
    {
        id: 'at-3', course: 'CHM401', title: 'Week 5: thermodynamics revision', date: '13 Nov 2026',
        time: '10:00 - 12:00', present: 38, absent: 3, excused: 0, state: 'open', method: 'Manual',
    },
    {
        id: 'at-4', course: 'BSC205', title: 'Practical session: slide preparation', date: '16 Nov 2026',
        time: '08:00 - 11:00', present: 0, absent: 0, excused: 0, state: 'scheduled', method: 'QR',
    },
];

export const learners: Learner[] = [
    { value: 'lr-1', name: 'Blessing Okonkwo', matric: 'AOU/2023/0412', percent: 92, counted: 11, total: 12 },
    { value: 'lr-2', name: 'Chinedu Okafor', matric: 'AOU/2024/1187', percent: 78, counted: 7, total: 9 },
    { value: 'lr-3', name: 'Aisha Bello', matric: 'AOU/2023/0288', percent: 100, counted: 12, total: 12 },
    { value: 'lr-4', name: 'Emeka Uzoma', matric: 'AOU/2022/0067', percent: 64, counted: 7, total: 11 },
    { value: 'lr-5', name: 'Fatima Sanni', matric: 'AOU/2024/1322', percent: 40, counted: 4, total: 10 },
    { value: 'lr-6', name: 'Oluwaseun Ajayi', matric: 'AOU/2023/0901', percent: 88, counted: 7, total: 8 },
];

export const roster: RosterLearner[] = [
    { value: 'lr-1', name: 'Blessing Okonkwo', matric: 'AOU/2023/0412', mark: 'present' },
    { value: 'lr-2', name: 'Chinedu Okafor', matric: 'AOU/2024/1187', mark: 'absent' },
    { value: 'lr-3', name: 'Aisha Bello', matric: 'AOU/2023/0288', mark: 'present' },
    { value: 'lr-4', name: 'Emeka Uzoma', matric: 'AOU/2022/0067', mark: 'absent' },
    { value: 'lr-5', name: 'Fatima Sanni', matric: 'AOU/2024/1322', mark: 'excused' },
    { value: 'lr-6', name: 'Oluwaseun Ajayi', matric: 'AOU/2023/0901', mark: 'present' },
];

const bands = [
    { label: '90% and above', count: 48, color: 'bg-emerald-500', upperExclusive: null },
    { label: '70 to 89%', count: 62, color: 'bg-blue-500', upperExclusive: 90 },
    { label: '50 to 69%', count: 31, color: 'bg-amber-500', upperExclusive: 70 },
    { label: 'Below 50%', count: 17, color: 'bg-rose-500', upperExclusive: 50 },
] as const;

export const attendanceDesk = {
    attendanceSessions,
    learners,
    bands,
    sessionCount: 12,
    codeSuffix: '1209',
    roster,
};
