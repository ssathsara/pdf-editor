import { useState, type FormEvent } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { AuthLayout } from './AuthLayout';
import { Button } from '@/components/ui/Button';
import { Field, Input } from '@/components/ui/Input';
import { authApi } from '@/services/auth';
import { ApiError } from '@/services/api';
import { toast } from '@/stores/toastStore';

export function ForgotPasswordPage() {
    const { t } = useTranslation();
    const [email, setEmail] = useState('');
    const [busy, setBusy] = useState(false);
    const [done, setDone] = useState<string | null>(null);
    const [error, setError] = useState<string>();

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(undefined);
        try {
            const res = await authApi.forgotPassword(email);
            setDone(res.message ?? '');
        } catch (err) {
            setError(err instanceof ApiError ? (err.fieldError('email') ?? err.message) : t('app.unknown_error'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <AuthLayout
            title={t('auth.reset_title')}
            subtitle={t('auth.reset_hint')}
            footer={
                <Link to="/app/login" className="font-medium text-accent hover:underline">
                    {t('auth.back_to_sign_in')}
                </Link>
            }
        >
            {done !== null ? (
                <p role="status" className="rounded-md bg-success-soft px-3 py-2.5 text-sm text-success">
                    {done}
                </p>
            ) : (
                <form onSubmit={submit} className="space-y-4">
                    <Field label={t('auth.email')} error={error}>
                        {(p) => <Input {...p} type="email" autoComplete="email" required autoFocus value={email} onChange={(e) => setEmail(e.target.value)} />}
                    </Field>
                    <Button type="submit" variant="primary" size="lg" className="w-full" loading={busy}>
                        {t('auth.send_link')}
                    </Button>
                </form>
            )}
        </AuthLayout>
    );
}

export function ResetPasswordPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const [params] = useSearchParams();
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<ApiError | null>(null);

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(null);
        try {
            const res = await authApi.resetPassword({
                token: params.get('token') ?? '',
                email: params.get('email') ?? '',
                password,
                password_confirmation: confirmation,
            });
            toast.success(res.message ?? '');
            navigate('/app/login', { replace: true });
        } catch (err) {
            setError(err instanceof ApiError ? err : new ApiError(t('app.unknown_error'), 0));
        } finally {
            setBusy(false);
        }
    };

    return (
        <AuthLayout title={t('auth.set_password')}>
            <form onSubmit={submit} className="space-y-4">
                {error && !error.fieldError('password') && (
                    <p role="alert" className="rounded-md bg-danger-soft px-3 py-2 text-sm text-danger">
                        {error.fieldError('email') ?? error.message}
                    </p>
                )}
                <Field label={t('auth.new_password')} error={error?.fieldError('password')}>
                    {(p) => <Input {...p} type="password" autoComplete="new-password" required autoFocus value={password} onChange={(e) => setPassword(e.target.value)} />}
                </Field>
                <Field label={t('auth.password_confirmation')}>
                    {(p) => <Input {...p} type="password" autoComplete="new-password" required value={confirmation} onChange={(e) => setConfirmation(e.target.value)} />}
                </Field>
                <Button type="submit" variant="primary" size="lg" className="w-full" loading={busy}>
                    {t('auth.set_password')}
                </Button>
            </form>
        </AuthLayout>
    );
}
