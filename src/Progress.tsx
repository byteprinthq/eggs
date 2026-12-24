import { useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { Button, Card, PanelLink, cn } from '@pterodactyl/sdk';
import { api, type Change } from './api';
import { Dot, Quiet } from './parts';
import { useWords } from './words';

export function Progress({ change, server, canSwitch, onChange }: { change: Change; server: string; canSwitch: boolean; onChange: () => void }) {
    const { t, problem } = useWords();
    const cancel = useMutation({ mutationFn: () => api.cancel(server), onSettled: onChange });
    const place = change.steps.indexOf(change.step);
    return (
        <Card className='eggsx-progress' title={t(change.undoing ? 'progress.undoing' : 'progress.title', { name: change.undoing ? change.from : change.to })}>
            {change.undoing && change.note && <p className='eggsx:mb-4'>{t(`why.${change.note}`)}</p>}
            {!change.undoing && (
                <ol className='eggsx-steps eggsx:space-y-2.5' aria-live='polite'>
                    {change.steps.map((step, index) => (
                        <li key={step} aria-current={index === place ? 'step' : undefined} className={cn('eggsx-step eggsx:flex eggsx:items-center eggsx:gap-3', index > place && 'eggsx-quiet', index === place && 'eggsx:font-medium')}>
                            <Dot mood={index < place ? 'good' : index === place ? 'now' : 'quiet'} />
                            {t(`steps.${step}`)}
                        </li>
                    ))}
                </ol>
            )}
            {change.undoing && (
                <p className='eggsx-step eggsx:flex eggsx:items-center eggsx:gap-3 eggsx:font-medium' aria-live='polite'>
                    <Dot mood='now' />
                    {t(change.waiting === 'installer' ? 'progress.installer' : 'progress.returning')}
                </p>
            )}
            {change.waiting === 'node' && <p className='eggsx:mt-4'>{t('progress.node')}</p>}
            <div className='eggsx:mt-5 eggsx:flex eggsx:flex-wrap eggsx:items-center eggsx:justify-between eggsx:gap-3'>
                <Quiet>{t('progress.leave', { user: change.by })}</Quiet>
                {canSwitch && change.can_cancel && (
                    <Button className='eggsx-cancel eggsx:min-h-10' isSecondary color='grey' isLoading={cancel.isPending || change.cancelling} onClick={() => cancel.mutate()}>
                        {t('progress.cancel')}
                    </Button>
                )}
            </div>
            {cancel.error && (
                <p role='alert' className='eggsx-error eggsx:mt-2 eggsx:text-sm'>
                    {problem(cancel.error)}
                </p>
            )}
        </Card>
    );
}

/** How the last change ended, until somebody has read it. */
export function Outcome({ change, waits, id }: { change: Change; waits: boolean; id: string }) {
    const { t } = useWords();
    const [seen, setSeen] = useState(() => localStorage.getItem('eggsx-seen') === String(change.id));
    const fresh = change.finished !== null && Date.now() - new Date(change.finished).getTime() < 24 * 3600_000;
    if (seen || !fresh) return null;
    const good = change.status === 'done';
    return (
        <Card className='eggsx-outcome'>
            <div role='status' className='eggsx:flex eggsx:flex-wrap eggsx:items-center eggsx:justify-between eggsx:gap-x-6 eggsx:gap-y-3'>
                <div className='eggsx:min-w-0 eggsx:flex-1 eggsx:basis-64'>
                    <p className='eggsx:flex eggsx:items-center eggsx:gap-3 eggsx:font-medium'>
                        <Dot mood={good ? (change.note ? 'warn' : 'good') : change.status === 'failed' ? 'bad' : 'quiet'} />
                        <span className='eggsx:min-w-0 eggsx:break-words'>{good ? t('done.good', { name: change.to }) : t('done.back', { name: change.from })}</span>
                    </p>
                    {change.note && <Quiet className='eggsx:mt-1'>{t(`why.${change.note}`)}</Quiet>}
                    {good && waits && !change.note && change.files === 'keep' && <Quiet className='eggsx:mt-1'>{t('done.kept', { name: change.from })}</Quiet>}
                    {good && change.backup && <Quiet className='eggsx:mt-1'>{t('done.backup', { name: change.backup })}</Quiet>}
                </div>
                <div className='eggsx:flex eggsx:gap-5'>
                    {good && (
                        <PanelLink className='eggsx-link' destination={{ to: '/server/$id', params: { id } }}>
                            {t('done.console')}
                        </PanelLink>
                    )}
                    <button
                        type='button'
                        className='eggsx-link'
                        onClick={() => {
                            localStorage.setItem('eggsx-seen', String(change.id));
                            setSeen(true);
                        }}
                    >
                        {t('hide')}
                    </button>
                </div>
            </div>
        </Card>
    );
}
