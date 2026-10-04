import { useState, type FormEvent } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import { Briefcase, User } from 'lucide-react';
import { AuthLayout } from './AuthLayout';
import { Button } from '@/components/ui/Button';
import { Field, Input } from '@/components/ui/Input';
import { useRegister } from '@/hooks/useAuth';
import { ApiError } from '@/services/api';
import { cn } from '@/utils/cn';
import i18n from '@/i18n';

export function RegisterPage() {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const register = useRegister();
    const [form, setForm] = useState({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        account_type: 'personal' as 'personal' | 'business',
        organization_name: '',
    });
    const error = register.error instanceof ApiError ? register.error : null;
    const set = (key: keyof typeof form) => (e: { target: { value: string } }) => setForm((f) => ({ ...f, [key]: e.target.value }));

    const submit = (e: FormEvent) => {
        e.preventDefault();
        register.mutate(
            { ...form, organization_name: form.account_type === 'business' ? form.organization_name : undefined, locale: i18n.language },
            { onSuccess: () => navigate('/app/dashboard?welcome=1', { replace: true }) },
        );
    };

    const types = [
        { value: 'personal' as const, icon: User, label: t('auth.personal'), hint: t('auth.personal_hint') },
        { value: 'business' as const, icon: Briefcase, label: t('auth.business'), hint: t('auth.business_hint') },
    ];

    return (
        <AuthLayout
            title={t('auth.sign_up_title')}
            footer={
                <>
                    {t('auth.have_account')}{' '}
                    <Link to="/app/login" className="font-medium text-accent hover:underline">
                        {t('auth.sign_in')}
                    </Link>
                </>
            }
        >
            <form onSubmit={submit} className="space-y-4" noValidate>
                <fieldset>
                    <legend className="mb-2 text-[13px] font-medium">{t('auth.account_type')}</legend>
                    <div className="grid grid-cols-2 gap-2">
                        {types.map(({ value, icon: Icon, label, hint }) => (
                            <label
                                key={value}
                                className={cn(
                                    'flex cursor-pointer flex-col gap-1 rounded-lg border p-3 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent',
                                    form.account_type === value ? 'border-accent bg-accent-soft' : 'border-line hover:bg-surface-2',
                                )}
                            >
                                <input type="radio" name="account_type" value={value} checked={form.account_type === value} onChange={set('account_type')} className="sr-only" />
                                <Icon className="size-4 text-accent" aria-hidden="true" />
                                <span className="text-sm font-medium">{label}</span>
                                <span className="text-[12px] text-muted">{hint}</span>
                            </label>
                        ))}
                    </div>
                </fieldset>
                {form.account_type === 'business' && (
                    <Field label={t('auth.organization_name')} error={error?.fieldError('organization_name')}>
                        {(p) => <Input {...p} value={form.organization_name} onChange={set('organization_name')} required autoComplete="organization" />}
                    </Field>
                )}
                <Field label={t('auth.name')} error={error?.fieldError('name')}>
                    {(p) => <Input {...p} value={form.name} onChange={set('name')} required autoComplete="name" />}
                </Field>
                <Field label={t('auth.email')} error={error?.fieldError('email')}>
                    {(p) => <Input {...p} type="email" value={form.email} onChange={set('email')} required autoComplete="email" />}
                </Field>
                <Field label={t('auth.password')} error={error?.fieldError('password')}>
                    {(p) => <Input {...p} type="password" value={form.password} onChange={set('password')} required autoComplete="new-password" minLength={8} />}
                </Field>
                <Field label={t('auth.password_confirmation')}>
                    {(p) => <Input {...p} type="password" value={form.password_confirmation} onChange={set('password_confirmation')} required autoComplete="new-password" />}
                </Field>
                <Button type="submit" variant="primary" size="lg" className="w-full" loading={register.isPending}>
                    {t('auth.sign_up')}
                </Button>
            </form>
        </AuthLayout>
    );
}
