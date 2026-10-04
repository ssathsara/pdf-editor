import type { LucideIcon } from 'lucide-react';
import {
    Archive,
    BarChart3,
    Bot,
    Clock,
    FilePen,
    FileSignature,
    FileStack,
    Folder,
    LayoutDashboard,
    LayoutTemplate,
    Plug,
    Settings,
    Share2,
    Star,
    Trash2,
    Users,
    Workflow,
    Wrench,
} from 'lucide-react';

export interface NavItem {
    key: string;
    labelKey: string;
    to: string;
    icon: LucideIcon;
    /** false = designed but not implemented yet; rendered disabled with an explanation. */
    available: boolean;
    children?: NavItem[];
    /** Plan feature / feature flag that must be on for this module. */
    feature?: string;
}

/**
 * Single source for the sidebar. Modules that are not implemented yet are
 * listed (so the product map is visible) but never look clickable.
 */
export const NAVIGATION: NavItem[] = [
    { key: 'dashboard', labelKey: 'nav.dashboard', to: '/app/dashboard', icon: LayoutDashboard, available: true },
    {
        key: 'documents',
        labelKey: 'nav.documents',
        to: '/app/documents',
        icon: FileStack,
        available: true,
        children: [
            { key: 'mine', labelKey: 'nav.my_documents', to: '/app/documents', icon: Folder, available: true },
            { key: 'shared', labelKey: 'nav.shared', to: '/app/shared', icon: Share2, available: true },
            { key: 'recent', labelKey: 'nav.recent', to: '/app/recent', icon: Clock, available: true },
            { key: 'favorites', labelKey: 'nav.favorites', to: '/app/favorites', icon: Star, available: true },
            { key: 'archived', labelKey: 'nav.archived', to: '/app/archived', icon: Archive, available: true },
            { key: 'trash', labelKey: 'nav.trash', to: '/app/trash', icon: Trash2, available: true },
        ],
    },
    { key: 'tools', labelKey: 'nav.pdf_tools', to: '/app/tools', icon: Wrench, available: true },
    { key: 'ai', labelKey: 'nav.ai', to: '/app/ai', icon: Bot, available: false, feature: 'ai_enabled' },
    { key: 'signatures', labelKey: 'nav.signatures', to: '/app/signatures', icon: FileSignature, available: false, feature: 'signatures_enabled' },
    { key: 'forms', labelKey: 'nav.forms', to: '/app/forms', icon: FilePen, available: false },
    { key: 'templates', labelKey: 'nav.templates', to: '/app/templates', icon: LayoutTemplate, available: false },
    { key: 'workflows', labelKey: 'nav.workflows', to: '/app/workflows', icon: Workflow, available: false, feature: 'workflows_enabled' },
    { key: 'teams', labelKey: 'nav.teams', to: '/app/teams', icon: Users, available: true, feature: 'team_workspaces' },
    { key: 'analytics', labelKey: 'nav.analytics', to: '/app/analytics', icon: BarChart3, available: false },
    { key: 'integrations', labelKey: 'nav.integrations', to: '/app/integrations', icon: Plug, available: false },
    { key: 'settings', labelKey: 'nav.settings', to: '/app/settings', icon: Settings, available: true },
];
