import { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { CheckCircle2, XCircle } from 'lucide-react';
import { membersApi } from '@/services/collaboration';
import { Spinner } from '@/components/ui/Feedback';

/** /app/invitations/:token — accepts a workspace invitation for the signed-in user. */
export function AcceptInvitationPage() {
    const { t } = useTranslation();
    const { token = '' } = useParams();
    const navigate = useNavigate();
    const client = useQueryClient();
    const [state, setState] = useState<{ status: 'working' | 'ok' | 'error'; message?: string }>({ status: 'working' });
    const started = useRef(false);

    useEffect(() => {
        if (started.current) return;
        started.current = true;
        membersApi.accept(token).then(
            (res) => {
                setState({ status: 'ok', message: res.message });
                void client.invalidateQueries();
                window.setTimeout(() => navigate('/app/dashboard'), 1500);
            },
            (e: Error) => setState({ status: 'error', message: e.message }),
        );
    }, [client, navigate, token]);

    return (
        <div role="status" className="flex min-h-[60vh] flex-col items-center justify-center gap-3 px-6 text-center">
            {state.status === 'working' && <Spinner />}
            {state.status === 'ok' && <CheckCircle2 className="size-8 text-success" aria-hidden="true" />}
            {state.status === 'error' && <XCircle className="size-8 text-danger" aria-hidden="true" />}
            <p className="text-[15px] font-medium">{state.status === 'working' ? t('members.accepting') : state.message}</p>
            {state.status === 'error' && (
                <Link to="/app/dashboard" className="text-sm text-accent hover:underline">
                    {t('errors.go_home')}
                </Link>
            )}
        </div>
    );
}
