import { useId, useRef, type KeyboardEvent, type ReactNode } from 'react';
import { Button, Dialog, Spinner, cn } from '@pterodactyl/sdk';
import { useWords } from './words';
import { mark } from './mark';

export function Trouble({ text, again }: { text: string; again: () => void }) {
    const { t } = useWords();
    return (
        <div role='alert' className='eggsx-problem eggsx:flex eggsx:flex-wrap eggsx:items-center eggsx:justify-between eggsx:gap-4'>
            <p className='eggsx:min-w-0 eggsx:flex-1'>{text}</p>
            <Button className='eggsx:min-h-10' isSecondary onClick={again}>
                {t('again')}
            </Button>
        </div>
    );
}

export const Quiet = ({ children, className }: { children: ReactNode; className?: string }) => <p className={cn('eggsx-quiet eggsx:text-sm', className)}>{children}</p>;

export function Empty({ title, text }: { title: string; text?: string }) {
    return (
        <div className='eggsx-empty eggsx:mx-auto eggsx:max-w-md eggsx:py-10 eggsx:text-center'>
            <p className='eggsx:font-medium'>{title}</p>
            {text && <Quiet className='eggsx:mt-1'>{text}</Quiet>}
        </div>
    );
}

export type Mood = 'good' | 'bad' | 'warn' | 'now' | 'quiet';
export const Dot = ({ mood }: { mood: Mood }) => <span aria-hidden className={`eggsx-dot eggsx-dot-${mood}`} />;

export interface Tab<T extends string> {
    id: T;
    name: string;
    count?: number;
}

/** Tabs that work with the arrow keys. */
export function Tabs<T extends string>({ all, now, label, onChange }: { all: Tab<T>[]; now: T; label: string; onChange: (id: T) => void }) {
    const list = useRef<HTMLDivElement>(null);
    const keys = (event: KeyboardEvent, place: number) => {
        const back = getComputedStyle(event.currentTarget).direction === 'rtl' ? 'ArrowRight' : 'ArrowLeft';
        const step = event.key === back ? -1 : event.key === 'ArrowLeft' || event.key === 'ArrowRight' ? 1 : 0;
        if (!step) return;
        const next = (place + step + all.length) % all.length;
        onChange(all[next]!.id);
        list.current?.querySelectorAll<HTMLElement>('[role=tab]')[next]?.focus();
    };
    return (
        <div ref={list} role='tablist' aria-label={label} className='eggsx-tabs eggsx:flex eggsx:gap-6 eggsx:border-b eggsx:border-border'>
            {all.map((tab, place) => (
                <button key={tab.id} type='button' role='tab' id={`eggsx-tab-${tab.id}`} aria-controls='eggsx-panel' aria-selected={tab.id === now} tabIndex={tab.id === now ? 0 : -1} className='eggsx-tab' onClick={() => onChange(tab.id)} onKeyDown={(event) => keys(event, place)}>
                    {tab.name}
                    {tab.count ? <span className='eggsx-tab-count eggsx:ms-1.5 eggsx:tabular-nums'>{tab.count}</span> : null}
                </button>
            ))}
        </div>
    );
}

export const Panel = ({ tab, children }: { tab: string; children: ReactNode }) => (
    <div key={tab} role='tabpanel' id='eggsx-panel' aria-labelledby={`eggsx-tab-${tab}`} className='eggsx-panel eggsx-rise'>
        {children}
    </div>
);

export function Field({ label, help, error, children }: { label: string; help?: ReactNode; error?: string; children: (id: string, describedBy: string | undefined) => ReactNode }) {
    const id = useId();
    const said = error ?? help;
    return (
        <div className='eggsx-field eggsx:min-w-0' data-wrong={error ? '' : undefined}>
            <label htmlFor={id} className='eggsx:mb-1.5 eggsx:block eggsx:text-sm eggsx:font-medium'>
                {label}
            </label>
            {children(id, said ? `${id}-help` : undefined)}
            {said && (
                <p id={`${id}-help`} role={error ? 'alert' : undefined} className={cn('eggsx:mt-1.5 eggsx:text-sm eggsx:break-words', error ? 'eggsx-error' : 'eggsx-quiet')}>
                    {said}
                </p>
            )}
        </div>
    );
}

/** One of several, as a row that can be pressed anywhere. Chosen: the edge in the accent colour. */
export function Choice({ name, checked, disabled, title, text, onChange }: { name: string; checked: boolean; disabled?: boolean; title: string; text: ReactNode; onChange: () => void }) {
    return (
        <label className={cn('eggsx-choice eggsx:block eggsx:rounded-lg eggsx:border eggsx:px-3.5 eggsx:py-3', disabled ? 'eggsx-choice-off' : 'eggsx:cursor-pointer')}>
            <input type='radio' className='eggsx:sr-only' name={name} checked={checked} disabled={disabled} onChange={onChange} />
            <span className='eggsx:block eggsx:font-medium'>{title}</span>
            <span className='eggsx-quiet eggsx:mt-0.5 eggsx:block eggsx:text-sm'>{text}</span>
        </label>
    );
}

/** A question before something that cannot be taken back. */
export function Ask({ title, text, yes, busy, error, danger = true, onYes, onClose }: { title: string; text: ReactNode; yes: string; busy: boolean; error?: string | null; danger?: boolean; onYes: () => void; onClose: () => void }) {
    const { t, dir } = useWords();
    return (
        <Dialog open onClose={busy ? () => undefined : onClose} title={title}>
            <div ref={mark} dir={dir} className='eggsx-dialog eggsx-ask'>
                <div>{text}</div>
                {error && (
                    <p role='alert' className='eggsx-error eggsx:mt-3 eggsx:text-sm'>
                        {error}
                    </p>
                )}
            </div>
            <Dialog.Footer>
                <Button className='eggsx:min-h-10' isSecondary color='grey' disabled={busy} onClick={onClose}>
                    {t('close')}
                </Button>
                <Button className='eggsx:min-h-10' color={danger ? 'red' : 'primary'} isLoading={busy} onClick={onYes}>
                    {yes}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}

export const Waiting = () => (
    <div className='eggsx-loading eggsx:flex eggsx:justify-center eggsx:py-12'>
        <Spinner size='large' />
    </div>
);
