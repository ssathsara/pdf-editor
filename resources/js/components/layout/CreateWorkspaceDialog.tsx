import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router-dom';
import { Dialog } from '@/components/ui/Dialog';
import { Button } from '@/components/ui/Button';
import { Field, Input } from '@/components/ui/Input';
import { organizationsApi } from '@/services/auth';
import { useSwitchOrganization } from '@/hooks/useAuth';
import { ApiError } from '@/services/api';
import { toast } from '@/stores/toastStore';

export function CreateWorkspaceDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const switchOrg = useSwitchOrganization();
    const [name, setName] = useState('');
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(undefined);
        try {
            const org = await organizationsApi.create({ name, type: 'business' });
            await switchOrg.mutateAsync(org.id);
            toast.success(t('app.saved'));
            setName('');
            onClose();
            navigate('/app/dashboard');
        } catch (err) {
            setError(err instanceof ApiError ? (err.fieldError('name') ?? err.message) : t('app.unknown_error'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={t('settings.create_workspace')}
            footer={
                <>
                    <Button onClick={onClose}>{t('app.cancel')}</Button>
                    <Button variant="primary" type="submit" form="create-workspace" loading={busy} disabled={!name.trim()}>
                        {t('app.create')}
                    </Button>
                </>
            }
        >
            <form id="create-workspace" onSubmit={submit}>
                <Field label={t('auth.organization_name')} error={error}>
                    {(p) => <Input {...p} autoFocus value={name} onChange={(e) => setName(e.target.value)} maxLength={120} />}
                </Field>
            </form>
        </Dialog>
    );
}
