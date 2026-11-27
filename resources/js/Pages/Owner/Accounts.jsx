import { Head, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    Eye,
    EyeOff,
    Info,
    KeyRound,
    Shield,
    UserCheck,
} from 'lucide-react';
import { useId, useRef, useState } from 'react';
import Modal from '../../Components/Modal';
import OwnerShell from '../../Components/OwnerShell';
import { formatDateTimeWib } from '../../lib/formatters';

export default function Accounts({ accounts = [] }) {
    const passwordInputId = useId();
    const passwordHintId = useId();
    const passwordErrorId = useId();
    const confirmInputId = useId();
    const confirmErrorId = useId();

    const passwordRef = useRef(null);
    const confirmRef = useRef(null);

    const [editingAccount, setEditingAccount] = useState(null);
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirm, setShowConfirm] = useState(false);
    const [localErrors, setLocalErrors] = useState({});
    const [touchedFields, setTouchedFields] = useState({});
    const [liveAnnouncement, setLiveAnnouncement] = useState('');

    const form = useForm({
        password: '',
        password_confirmation: '',
    });

    function openPasswordModal(account) {
        form.clearErrors();
        form.reset();
        setLocalErrors({});
        setTouchedFields({});
        setLiveAnnouncement('');
        setShowPassword(false);
        setShowConfirm(false);
        setEditingAccount(account);
    }

    function validateField(field, value, allData = form.data) {
        if (field === 'password') {
            if (!value) {
                return 'Kata sandi baru wajib diisi.';
            }
            if (value.length < 8) {
                return 'Kata sandi minimal 8 karakter.';
            }
            if (value.length > 128) {
                return 'Kata sandi maksimal 128 karakter.';
            }
            return null;
        }

        if (field === 'password_confirmation') {
            if (!value) {
                return 'Konfirmasi kata sandi wajib diisi.';
            }
            if (value !== allData.password) {
                return 'Konfirmasi kata sandi tidak cocok.';
            }
            return null;
        }

        return null;
    }

    function handleBlur(field) {
        if (!touchedFields[field]) {
            return;
        }

        const error = validateField(field, form.data[field], form.data);
        setLocalErrors((prev) => ({ ...prev, [field]: error }));
        if (error) {
            setLiveAnnouncement(error);
        }
    }

    function handleSubmit(event) {
        event.preventDefault();
        if (!editingAccount || form.processing) {
            return;
        }

        const nextErrors = {
            password: validateField('password', form.data.password, form.data),
            password_confirmation: validateField(
                'password_confirmation',
                form.data.password_confirmation,
                form.data
            ),
        };
        setLocalErrors(nextErrors);
        setTouchedFields({ password: true, password_confirmation: true });

        if (nextErrors.password) {
            setLiveAnnouncement(nextErrors.password);
            passwordRef.current?.focus();
            return;
        }
        if (nextErrors.password_confirmation) {
            setLiveAnnouncement(nextErrors.password_confirmation);
            confirmRef.current?.focus();
            return;
        }

        form.put(`/owner/accounts/${editingAccount.id}/password`, {
            preserveScroll: true,
            onSuccess: () => {
                setEditingAccount(null);
                form.reset();
            },
        });
    }

    const passwordErr = localErrors.password || form.errors.password || null;
    const confirmErr = localErrors.password_confirmation || form.errors.password_confirmation || null;

    return (
        <OwnerShell
            title="Akun & Kata Sandi"
            subtitle="Kelola kredensial akun Owner dan akun Kasir tunggal untuk operasional tablet Warung Asfarzah."
        >
            <Head title="Akun & Kata Sandi Owner" />

            <div className="space-y-6">
                <div className="flex items-start gap-3 rounded-xl border border-border bg-brand-soft/45 px-4 py-3.5 text-sm text-ink">
                    <Info className="mt-0.5 h-5 w-5 shrink-0 text-brand" strokeWidth={1.75} aria-hidden="true" />
                    <div>
                        <p className="font-semibold text-ink">Pola Akun Kasir Tunggal &amp; Nama Kasir Jaga</p>
                        <p className="mt-0.5 text-xs leading-relaxed text-ink-secondary">
                            Operasional kasir cukup menggunakan 1 akun login bersama pada tablet. Petugas yang bergantian jaga (misalnya Rina lalu Sari) mengisi dan mengganti <strong>Nama Kasir Jaga</strong> langsung dari layar kasir tanpa perlu membuat akun login baru dan tanpa keluar aplikasi.
                        </p>
                    </div>
                </div>

                <section aria-label="Daftar Akun Sistem" className="grid grid-cols-1 gap-4 md:grid-cols-2">
                    {accounts.map((account) => {
                        const isOwner = account.role === 'owner';

                        return (
                            <article
                                key={account.id}
                                className="flex flex-col justify-between rounded-xl border border-border bg-surface p-5"
                            >
                                <div>
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="flex items-center gap-3">
                                            <div
                                                className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-lg ${
                                                    isOwner
                                                        ? 'bg-brand-soft text-brand-soft-text'
                                                        : 'bg-info-tint text-info-text'
                                                }`}
                                            >
                                                {isOwner ? (
                                                    <Shield className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                                                ) : (
                                                    <UserCheck className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                                                )}
                                            </div>
                                            <div>
                                                <h2 className="text-base font-bold text-ink">{account.name}</h2>
                                                <p className="text-sm text-ink-secondary">{account.email}</p>
                                            </div>
                                        </div>

                                        <span
                                            className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                                account.is_active
                                                    ? 'bg-success-tint text-success-text'
                                                    : 'bg-danger-tint text-danger-text'
                                            }`}
                                        >
                                            <CheckCircle2 className="h-3.5 w-3.5" strokeWidth={1.75} aria-hidden="true" />
                                            <span>{account.is_active ? 'Aktif' : 'Nonaktif'}</span>
                                        </span>
                                    </div>

                                    <div className="mt-4 flex flex-wrap items-center gap-2 text-xs text-ink-secondary">
                                        <span
                                            className={`inline-flex rounded-full px-2.5 py-0.5 font-semibold ${
                                                isOwner
                                                    ? 'bg-brand-soft text-brand-soft-text'
                                                    : 'bg-surface-subtle text-ink'
                                            }`}
                                        >
                                            Peran: {isOwner ? 'Owner (Akses Penuh)' : 'Kasir Operasional'}
                                        </span>
                                        {account.updated_at && (
                                            <span className="tabular-nums text-ink-muted">
                                                Diperbarui: {formatDateTimeWib(account.updated_at)}
                                            </span>
                                        )}
                                    </div>
                                </div>

                                <div className="mt-5 border-t border-border pt-4">
                                    <button
                                        type="button"
                                        onClick={() => openPasswordModal(account)}
                                        className="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink transition-colors hover:bg-surface-subtle focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                                    >
                                        <KeyRound className="h-4 w-4 text-brand" strokeWidth={1.75} aria-hidden="true" />
                                        <span>Ubah Kata Sandi</span>
                                    </button>
                                </div>
                            </article>
                        );
                    })}
                </section>
            </div>

            <Modal
                open={Boolean(editingAccount)}
                onClose={() => !form.processing && setEditingAccount(null)}
                closeDisabled={form.processing}
                title={editingAccount ? `Ubah Kata Sandi: ${editingAccount.name}` : 'Ubah Kata Sandi'}
                description={editingAccount ? `Akun login: ${editingAccount.email}` : ''}
            >
                <div className="sr-only" aria-live="polite">
                    {liveAnnouncement}
                </div>

                <form onSubmit={handleSubmit} noValidate className="space-y-4">
                    <div>
                        <label htmlFor={passwordInputId} className="block text-sm font-semibold text-ink">
                            Kata Sandi Baru <span className="text-danger">*</span>
                        </label>
                        <p id={passwordHintId} className="mt-0.5 text-xs text-ink-muted">
                            Minimal 8 karakter, maksimal 128 karakter.
                        </p>
                        <div className="relative mt-1.5">
                            <input
                                ref={passwordRef}
                                id={passwordInputId}
                                name="password"
                                type={showPassword ? 'text' : 'password'}
                                required
                                minLength={8}
                                maxLength={128}
                                autoComplete="new-password"
                                value={form.data.password}
                                onChange={(e) => {
                                    const nextVal = e.target.value;
                                    form.setData('password', nextVal);
                                    form.clearErrors('password');
                                    setTouchedFields((prev) => ({ ...prev, password: true }));
                                    setLocalErrors((prev) => ({ ...prev, password: null }));
                                }}
                                onBlur={() => handleBlur('password')}
                                aria-invalid={passwordErr ? 'true' : 'false'}
                                aria-describedby={[passwordHintId, passwordErr ? passwordErrorId : null].filter(Boolean).join(' ')}
                                className={`block min-h-11 w-full rounded-lg border bg-surface pr-12 pl-3.5 text-sm text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                    passwordErr ? 'border-danger' : 'border-border-strong'
                                }`}
                            />
                            <button
                                type="button"
                                onClick={() => setShowPassword((prev) => !prev)}
                                aria-pressed={showPassword}
                                aria-label={showPassword ? 'Sembunyikan kata sandi baru' : 'Tampilkan kata sandi baru'}
                                className="absolute top-0 right-0 inline-flex h-11 w-11 items-center justify-center rounded-r-lg text-ink-secondary hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                            >
                                {showPassword ? (
                                    <EyeOff className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                ) : (
                                    <Eye className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                )}
                            </button>
                        </div>
                        {passwordErr && (
                            <p id={passwordErrorId} className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                <span>{passwordErr}</span>
                            </p>
                        )}
                    </div>

                    <div>
                        <label htmlFor={confirmInputId} className="block text-sm font-semibold text-ink">
                            Konfirmasi Kata Sandi Baru <span className="text-danger">*</span>
                        </label>
                        <div className="relative mt-1.5">
                            <input
                                ref={confirmRef}
                                id={confirmInputId}
                                name="password_confirmation"
                                type={showConfirm ? 'text' : 'password'}
                                required
                                minLength={8}
                                maxLength={128}
                                autoComplete="new-password"
                                value={form.data.password_confirmation}
                                onChange={(e) => {
                                    form.setData('password_confirmation', e.target.value);
                                    form.clearErrors('password_confirmation');
                                    setTouchedFields((prev) => ({ ...prev, password_confirmation: true }));
                                    setLocalErrors((prev) => ({ ...prev, password_confirmation: null }));
                                }}
                                onBlur={() => handleBlur('password_confirmation')}
                                aria-invalid={confirmErr ? 'true' : 'false'}
                                aria-describedby={confirmErr ? confirmErrorId : undefined}
                                className={`block min-h-11 w-full rounded-lg border bg-surface pr-12 pl-3.5 text-sm text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                                    confirmErr ? 'border-danger' : 'border-border-strong'
                                }`}
                            />
                            <button
                                type="button"
                                onClick={() => setShowConfirm((prev) => !prev)}
                                aria-pressed={showConfirm}
                                aria-label={showConfirm ? 'Sembunyikan konfirmasi sandi' : 'Tampilkan konfirmasi sandi'}
                                className="absolute top-0 right-0 inline-flex h-11 w-11 items-center justify-center rounded-r-lg text-ink-secondary hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand"
                            >
                                {showConfirm ? (
                                    <EyeOff className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                ) : (
                                    <Eye className="h-4 w-4" strokeWidth={1.75} aria-hidden="true" />
                                )}
                            </button>
                        </div>
                        {confirmErr && (
                            <p id={confirmErrorId} className="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-danger-text">
                                <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                <span>{confirmErr}</span>
                            </p>
                        )}
                    </div>

                    <div className="flex items-center justify-end gap-3 border-t border-border pt-4">
                        <button
                            type="button"
                            onClick={() => setEditingAccount(null)}
                            disabled={form.processing}
                            className="min-h-11 rounded-lg border border-border-strong bg-surface px-4 text-sm font-semibold text-ink hover:bg-surface-subtle disabled:opacity-[0.48]"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="min-h-11 rounded-lg bg-brand px-5 text-sm font-semibold text-white transition-colors hover:bg-brand-hover disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            {form.processing ? 'Menyimpan...' : 'Simpan Kata Sandi'}
                        </button>
                    </div>
                </form>
            </Modal>
        </OwnerShell>
    );
}
