import { Link } from 'react-router-dom';

export function Logo({ to = '/app/dashboard' }: { to?: string }) {
    return (
        <Link to={to} className="flex items-center gap-2 rounded text-ink" aria-label="DocSpace">
            <svg viewBox="0 0 24 24" className="size-6" aria-hidden="true">
                <rect x="3" y="2" width="14" height="18" rx="2.5" fill="var(--accent)" />
                <rect x="7" y="5" width="14" height="17" rx="2.5" fill="var(--ink)" />
                <path d="M10.5 11.5h7M10.5 14.5h7M10.5 17.5h4.5" stroke="var(--bg)" strokeWidth="1.6" strokeLinecap="round" />
            </svg>
            <span className="text-[15px] font-semibold tracking-tight">DocSpace</span>
        </Link>
    );
}
