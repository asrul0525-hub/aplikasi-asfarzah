import { Head, useForm } from '@inertiajs/react';
import { AlertCircle, Eye, EyeOff, UtensilsCrossed } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';

export default function Login() {
    const emailId = useId();
    const passwordId = useId();
    const emailErrorId = useId();
    const passwordErrorId = useId();

    const emailRef = useRef(null);
    const passwordRef = useRef(null);
    const announceTimerRef = useRef(null);

    const [showPassword, setShowPassword] = useState(false);
    const [clientErrors, setClientErrors] = useState({});
    const [touched, setTouched] = useState({ email: false, password: false });
    const [liveAnnouncement, setLiveAnnouncement] = useState('');

    const { data, setData, post, processing, errors, clearErrors } = useForm({
        email: '',
        password: '',
    });

    const emailError = clientErrors.email || errors.email || '';
    const passwordError = clientErrors.password || errors.password || '';

    useEffect(() => {
        return () => {
            if (announceTimerRef.current) {
                clearTimeout(announceTimerRef.current);
                announceTimerRef.current = null;
            }
        };
    }, []);

    function validateField(field, value) {
        if (field === 'email') {
            if (!value.trim()) {
                return 'Email wajib diisi.';
            }
            if (emailRef.current && emailRef.current.validity.typeMismatch) {
                return 'Masukkan alamat email yang valid.';
            }
            return '';
        }

        if (field === 'password') {
            if (!value) {
                return 'Kata sandi wajib diisi.';
            }
            return '';
        }

        return '';
    }

    function scheduleAnnouncement(message) {
        if (announceTimerRef.current) {
            clearTimeout(announceTimerRef.current);
            announceTimerRef.current = null;
        }
        setLiveAnnouncement('');
        if (!message) {
            return;
        }
        announceTimerRef.current = setTimeout(() => {
            announceTimerRef.current = null;
            setLiveAnnouncement(message);
        }, 350);
    }

    function handleFieldChange(field, value) {
        setData(field, value);
        clearErrors(field);

        if (clientErrors[field]) {
            const nextError = validateField(field, value);
            setClientErrors((prev) => ({ ...prev, [field]: nextError }));
            if (!nextError) {
                if (announceTimerRef.current) {
                    clearTimeout(announceTimerRef.current);
                    announceTimerRef.current = null;
                }
                setLiveAnnouncement('');
            }
        }
    }

    function handleFieldBlur(field) {
        if (!touched[field]) {
            return;
        }
        const message = validateField(field, data[field]);
        setClientErrors((prev) => ({ ...prev, [field]: message }));
        if (message) {
            const label = field === 'email' ? 'Email' : 'Kata sandi';
            scheduleAnnouncement(`${label}: ${message}`);
        }
    }

    function handleSubmit(event) {
        event.preventDefault();

        if (announceTimerRef.current) {
            clearTimeout(announceTimerRef.current);
            announceTimerRef.current = null;
        }
        setLiveAnnouncement('');

        const nextEmailError = validateField('email', data.email);
        const nextPasswordError = validateField('password', data.password);

        setTouched({ email: true, password: true });
        setClientErrors({
            email: nextEmailError,
            password: nextPasswordError,
        });

        if (nextEmailError) {
            emailRef.current?.focus();
            return;
        }

        if (nextPasswordError) {
            passwordRef.current?.focus();
            return;
        }

        post('/login', {
            onError: (serverErrors) => {
                if (serverErrors.email) {
                    emailRef.current?.focus();
                } else if (serverErrors.password) {
                    passwordRef.current?.focus();
                }
            },
        });
    }

    return (
        <div className="flex min-h-screen flex-col justify-center bg-canvas px-4 py-10 text-ink sm:px-6">
            <Head title="Masuk" />

            <div aria-live="polite" className="sr-only">
                {liveAnnouncement}
            </div>

            <main className="mx-auto w-full max-w-md">
                <div className="rounded-xl border border-border bg-surface p-6 sm:p-8">
                    <div className="flex items-center gap-3">
                        <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-brand text-white">
                            <UtensilsCrossed className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                        </div>
                        <div>
                            <h1 className="text-2xl font-bold leading-tight text-ink">
                                Masuk ke Warung Asfarzah
                            </h1>
                            <p className="mt-0.5 text-sm text-ink-secondary">
                                Akses operasional kasir dan pembukuan owner
                            </p>
                        </div>
                    </div>

                    <form
                        method="post"
                        action="/login"
                        onSubmit={handleSubmit}
                        noValidate
                        className="mt-6 space-y-5"
                    >
                        <div>
                            <label
                                htmlFor={emailId}
                                className="block text-sm font-semibold text-ink"
                            >
                                Email <span aria-hidden="true" className="text-danger">*</span>
                            </label>
                            <input
                                ref={emailRef}
                                id={emailId}
                                name="email"
                                type="email"
                                required
                                autoComplete="username"
                                spellCheck={false}
                                enterKeyHint="next"
                                value={data.email}
                                onChange={(e) => {
                                    setTouched((prev) => ({ ...prev, email: true }));
                                    handleFieldChange('email', e.target.value);
                                }}
                                onBlur={() => handleFieldBlur('email')}
                                aria-invalid={emailError ? 'true' : 'false'}
                                aria-describedby={emailError ? emailErrorId : undefined}
                                placeholder="nama@asfarzah.local"
                                className={`mt-1.5 block min-h-12 w-full rounded-lg border bg-surface px-3.5 text-base text-ink placeholder:text-ink-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 focus-visible:ring-offset-surface ${
                                    emailError ? 'border-danger' : 'border-border-strong'
                                }`}
                            />
                            {emailError && (
                                <p
                                    id={emailErrorId}
                                    className="mt-1.5 flex items-center gap-1.5 text-sm font-medium text-danger-text"
                                >
                                    <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                    <span>{emailError}</span>
                                </p>
                            )}
                        </div>

                        <div>
                            <label
                                htmlFor={passwordId}
                                className="block text-sm font-semibold text-ink"
                            >
                                Kata Sandi <span aria-hidden="true" className="text-danger">*</span>
                            </label>
                            <div className="relative mt-1.5">
                                <input
                                    ref={passwordRef}
                                    id={passwordId}
                                    name="password"
                                    type={showPassword ? 'text' : 'password'}
                                    required
                                    autoComplete="current-password"
                                    enterKeyHint="done"
                                    value={data.password}
                                    onChange={(e) => {
                                        setTouched((prev) => ({ ...prev, password: true }));
                                        handleFieldChange('password', e.target.value);
                                    }}
                                    onBlur={() => handleFieldBlur('password')}
                                    aria-invalid={passwordError ? 'true' : 'false'}
                                    aria-describedby={passwordError ? passwordErrorId : undefined}
                                    placeholder="Masukkan kata sandi"
                                    className={`block min-h-12 w-full rounded-lg border bg-surface py-2.5 pl-3.5 pr-12 text-base text-ink placeholder:text-ink-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 focus-visible:ring-offset-surface ${
                                        passwordError ? 'border-danger' : 'border-border-strong'
                                    }`}
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPassword((prev) => !prev)}
                                    aria-pressed={showPassword}
                                    aria-label={showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'}
                                    className="absolute inset-y-0 right-0 flex w-12 items-center justify-center rounded-r-lg text-ink-secondary transition-colors hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2"
                                >
                                    {showPassword ? (
                                        <EyeOff className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                                    ) : (
                                        <Eye className="h-5 w-5" strokeWidth={1.75} aria-hidden="true" />
                                    )}
                                </button>
                            </div>
                            {passwordError && (
                                <p
                                    id={passwordErrorId}
                                    className="mt-1.5 flex items-center gap-1.5 text-sm font-medium text-danger-text"
                                >
                                    <AlertCircle className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
                                    <span>{passwordError}</span>
                                </p>
                            )}
                        </div>

                        <button
                            type="submit"
                            disabled={processing}
                            className="inline-flex min-h-12 w-full items-center justify-center rounded-lg bg-brand px-4 text-sm font-semibold text-white transition-colors hover:bg-brand-hover focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 focus-visible:ring-offset-surface disabled:cursor-not-allowed disabled:opacity-[0.48]"
                        >
                            {processing ? 'Memproses...' : 'Masuk'}
                        </button>
                    </form>
                </div>
            </main>
        </div>
    );
}
