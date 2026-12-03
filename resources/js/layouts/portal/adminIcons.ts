import {
    Bell,
    BookOpen,
    Building2,
    CalendarCheck,
    CalendarDays,
    ChartNoAxesCombined,
    ClipboardList,
    FileText,
    GraduationCap,
    LayoutDashboard,
    Layers,
    MessageSquare,
    Settings,
    Target,
    Timer,
    TrendingUp,
    Upload,
    Users,
    Video,
    type LucideIcon,
} from 'lucide-react';

const icons: Record<string, LucideIcon> = {
    bell: Bell,
    book: BookOpen,
    calendar: CalendarDays,
    'calendar-check': CalendarCheck,
    chart: ChartNoAxesCombined,
    chat: MessageSquare,
    clipboard: ClipboardList,
    dashboard: LayoutDashboard,
    document: FileText,
    graduation: GraduationCap,
    hierarchy: Building2,
    layers: Layers,
    settings: Settings,
    target: Target,
    timer: Timer,
    trend: TrendingUp,
    upload: Upload,
    users: Users,
    video: Video,
};

export function adminIcon(name: string): LucideIcon {
    return icons[name] ?? LayoutDashboard;
}
