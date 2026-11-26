import { Volume2, VolumeX } from 'lucide-react';

let sharedAudioContext = null;

function getAudioContext() {
    if (typeof window === 'undefined') {
        return null;
    }

    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx) {
        return null;
    }

    if (!sharedAudioContext) {
        sharedAudioContext = new AudioCtx();
    }

    return sharedAudioContext;
}

function scheduleChimeTones(ctx) {
    const now = ctx.currentTime;
    const notes = [
        { frequency: 783.99, start: now, duration: 0.16 },
        { frequency: 1046.5, start: now + 0.14, duration: 0.26 },
    ];

    notes.forEach(({ frequency, start, duration }) => {
        const oscillator = ctx.createOscillator();
        const gain = ctx.createGain();

        oscillator.type = 'sine';
        oscillator.frequency.setValueAtTime(frequency, start);

        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(0.18, start + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);

        oscillator.connect(gain);
        gain.connect(ctx.destination);

        oscillator.start(start);
        oscillator.stop(start + duration + 0.02);
    });
}

export function unlockAudioAlert() {
    try {
        const ctx = getAudioContext();
        if (ctx && ctx.state === 'suspended') {
            ctx.resume().catch(() => {});
        }
    } catch {
        // Ignore browser autoplay restrictions before interaction
    }
}

export function playNewOrderChime() {
    try {
        const ctx = getAudioContext();
        if (!ctx) {
            return;
        }

        if (ctx.state === 'suspended') {
            ctx.resume()
                .then(() => {
                    if (ctx.state === 'running') {
                        scheduleChimeTones(ctx);
                    }
                })
                .catch(() => {});
            return;
        }

        if (ctx.state === 'running') {
            scheduleChimeTones(ctx);
        }
    } catch {
        // Safe no-op if Web Audio API is unavailable or blocked
    }
}

export default function AudioAlertToggle({ enabled, onToggle }) {
    function handleClick() {
        if (!enabled) {
            unlockAudioAlert();
        }
        onToggle();
    }

    return (
        <button
            type="button"
            onClick={handleClick}
            aria-pressed={enabled}
            className={`inline-flex min-h-12 items-center gap-2 rounded-lg border px-3.5 text-sm font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2 ${
                enabled
                    ? 'border-warning-border bg-warning-tint text-warning-text hover:bg-warning-tint/80'
                    : 'border-border-strong bg-surface text-ink-secondary hover:bg-surface-subtle hover:text-ink'
            }`}
        >
            {enabled ? (
                <Volume2 className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
            ) : (
                <VolumeX className="h-4 w-4 shrink-0" strokeWidth={1.75} aria-hidden="true" />
            )}
            <span>{enabled ? 'Suara Aktif' : 'Suara Bisu'}</span>
        </button>
    );
}
