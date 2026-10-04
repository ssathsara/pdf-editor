import { useState, type FormEvent } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { AuthLayout } from './AuthLayout';
import { Button } from '@/components/ui/Button';
import { Checkbox, Field, Input } from '@/components/ui/Input';
import { useLogin } from '@/hooks/useAuth';
import { ApiError } from '@/services/api';

/** Only allow in-app redirects (prevents open-redirects via ?redirect=). */
export function safeRedirect(target: string | null): string {
    if (!target || target.startsWith('//') || target.includes('\\')) return '/app/dashboard';
    return target.startsWith('/app/') || /^\/s\/[A-Za-z0-9_-]{20,100}$/.test(target) ? target : '/app/dashboard';
}

export function LoginPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const [params] = useSearchParams();
    const login = useLogin();
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [remember, setRemember] = useState(true);

    const error = login.error instanceof ApiError ? login.error : null;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        login.mutate({ email, password, remember }, { onSuccess: () => navigate(safeRedirect(params.get('redirect')), { replace: true }) });
    };

    return (
        <AuthLayout
            title={t('auth.sign_in_title')}
            footer={
                <>
                    {t('auth.no_account')}{' '}
                    <Link to="/app/register" className="font-medium text-accent hover:underline">
                        {t('auth.sign_up')}
                    </Link>
                </>
            }
        >
            <form onSubmit={submit} className="space-y-4" noValidate>
                {error && !error.fieldError('email') && (
                    <p role="alert" className="rounded-md bg-danger-soft px-3 py-2 text-sm text-danger">
                        {error.message}
                    </p>
                )}
                <Field label={t('auth.email')} error={error?.fieldError('email')}>
                    {(p) => <Input {...p} type="email" autoComplete="email" required autoFocus value={email} onChange={(e) => setEmail(e.target.value)} />}
                </Field>
                <Field
                    label={t('auth.password')}
                    error={error?.fieldError('password')}
                    trailing={
                        <Link to="/app/forgot-password" className="text-[12.5px] text-accent hover:underline">
                            {t('auth.forgot')}
                        </Link>
                    }
                >
                    {(p) => <Input {...p} type="password" autoComplete="current-password" required value={password} onChange={(e) => setPassword(e.target.value)} />}
                </Field>
                <Checkbox label={t('auth.remember')} checked={remember} onChange={(e) => setRemember(e.target.checked)} />
                <Button type="submit" variant="primary" size="lg" className="w-full" loading={login.isPending}>
                    {t('auth.sign_in')}
                </Button>
            </form>
        </AuthLayout>
    );
}
