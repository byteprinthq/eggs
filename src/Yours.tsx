import { useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Button, Card } from '@pterodactyl/sdk';
import { api, type Change, type Kept, type PageData } from './api';
import { Picture } from './Drawing';
import { Ask, Dot, Empty, Quiet } from './parts';
import { ago, clock, day, exactly, size, useWords } from './words';

export function Yours({ data, server, onBack, onChange }: { data: PageData; server: string; onBack: (kept: number) => void; onChange: () => void }) {
    const { t, locale, problem } = useWords();
    const [going, setGoing] = useState<Kept | null>(null);
    const remove = useMutation({
        mutationFn: (kept: number) => api.remove(server, kept),
        onSuccess: () => {
            setGoing(null);
            onChange();
        },
    });
    const waiting = data.kept.filter((one) => !one.leaving).length;
    return (
        <div className='eggsx-yours eggsx:flex eggsx:flex-col eggsx:gap-6'>
            <Card className='eggsx-kept-list'>
                {data.kept.length === 0 ? (
                    <Empty title={t('yours.none')} text={t('yours.none_text')} />
                ) : (
                    <>
                        {data.left_today === 0 && data.can_switch && <Quiet className='eggsx:mb-2'>{t('stops.today', { count: data.per_day, when: clock(data.again, locale) })}</Quiet>}
                        {data.keep > 0 && <Quiet>{t('yours.count', { count: waiting, most: data.keep })}</Quiet>}
                        <ul className='eggsx:divide-y eggsx:divide-border'>
                            {data.kept.map((one) => (
                                <li key={one.id} className='eggsx-kept eggsx:flex eggsx:flex-wrap eggsx:items-center eggsx:gap-x-4 eggsx:gap-y-3 eggsx:py-4' data-kept={one.id}>
                                    <Picture of={one} className='eggsx:aspect-video eggsx:w-24 eggsx:shrink-0 eggsx:rounded-md' />
                                    <div className='eggsx:min-w-0 eggsx:flex-1 eggsx:basis-40'>
                                        <p className='eggsx-kept-name eggsx:font-medium eggsx:break-words'>
                                            <bdi>{one.name}</bdi>
                                        </p>
                                        <Quiet className='eggsx:flex eggsx:flex-wrap eggsx:gap-x-4'>
                                            {one.size !== null && <bdi>{t('yours.about', { size: size(one.size, locale) })}</bdi>}
                                            {one.at && (
                                                <time dateTime={one.at} title={exactly(one.at, locale)}>
                                                    {t('yours.since', { date: day(one.at, locale) })}
                                                </time>
                                            )}
                                        </Quiet>
                                        {!one.back && !one.leaving && <Quiet className='eggsx:mt-0.5'>{t(data.barred === 'closed' ? 'barred.closed' : 'yours.gone')}</Quiet>}
                                    </div>
                                    {one.leaving ? (
                                        <Quiet>{t('yours.leaving')}</Quiet>
                                    ) : (
                                        <div className='eggsx:flex eggsx:gap-2'>
                                            {data.can_delete && (
                                                <Button className='eggsx-remove eggsx:min-h-10' isSecondary color='grey' aria-label={t('yours.delete_name', { name: one.name })} onClick={() => setGoing(one)}>
                                                    {t('yours.delete')}
                                                </Button>
                                            )}
                                            {data.can_switch && one.back && (
                                                <Button className='eggsx-back eggsx:min-h-10' disabled={data.left_today === 0} aria-label={t('yours.play_name', { name: one.name })} onClick={() => onBack(one.id)}>
                                                    {t('yours.play')}
                                                </Button>
                                            )}
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </>
                )}
                {data.kept.length > 0 && <Room server={server} count={data.kept.length} />}
            </Card>
            {data.history.length > 0 && <History all={data.history} />}
            {going && (
                <Ask
                    title={t('yours.ask', { name: going.name })}
                    text={t('yours.ask_text')}
                    yes={t('yours.delete')}
                    busy={remove.isPending}
                    error={remove.error ? problem(remove.error) : null}
                    onYes={() => remove.mutate(going.id)}
                    onClose={() => {
                        remove.reset();
                        setGoing(null);
                    }}
                />
            )}
        </div>
    );
}

/** The disk: what the game now takes, what the waiting ones take, what is free. */
function Room({ server, count }: { server: string; count: number }) {
    const { t, locale } = useWords();
    const { data } = useQuery({ queryKey: ['eggsx', server, 'room', count], queryFn: () => api.room(server), retry: false, staleTime: 20_000 });
    if (!data) return null;
    const all = data.limit || data.used || 1;
    const part = (bytes: number) => ({ width: `${Math.min(100, (100 * bytes) / all)}%` });
    return (
        <div className='eggsx-room eggsx:border-t eggsx:border-border eggsx:pt-4'>
            <div className='eggsx-bar eggsx:flex eggsx:h-2.5 eggsx:overflow-hidden eggsx:rounded-full' aria-hidden>
                <span className='eggsx-bar-now' style={part(data.now ?? 0)} />
                <span className='eggsx-bar-kept' style={part(Math.min(data.kept ?? 0, data.used ?? 0))} />
            </div>
            <ul className='eggsx:mt-2.5 eggsx:flex eggsx:flex-wrap eggsx:gap-x-5 eggsx:gap-y-1 eggsx:text-sm'>
                <li className='eggsx:flex eggsx:items-center eggsx:gap-2'>
                    <span aria-hidden className='eggsx-dot eggsx-bar-now' />
                    {t('room.now', { size: data.now === null ? t('plan.disk_unknown') : size(data.now, locale) })}
                </li>
                <li className='eggsx:flex eggsx:items-center eggsx:gap-2'>
                    <span aria-hidden className='eggsx-dot eggsx-bar-kept' />
                    {t('room.kept', { size: data.kept === null ? t('plan.disk_unknown') : size(data.kept, locale) })}
                </li>
                {data.limit > 0 && data.used !== null && <li className='eggsx-quiet'>{t('room.free', { size: size(Math.max(0, data.limit - data.used), locale), limit: size(data.limit, locale) })}</li>}
            </ul>
        </div>
    );
}

function History({ all }: { all: Change[] }) {
    const { t, locale } = useWords();
    const [open, setOpen] = useState(false);
    return (
        <Card className='eggsx-history' title={t('history.title')}>
            <ul className='eggsx:divide-y eggsx:divide-border'>
                {(open ? all : all.slice(0, 5)).map((one) => (
                    <li key={one.id} className='eggsx-entry eggsx:flex eggsx:flex-wrap eggsx:items-baseline eggsx:justify-between eggsx:gap-x-4 eggsx:gap-y-1 eggsx:py-3'>
                        <div className='eggsx:min-w-0'>
                            <p className='eggsx:flex eggsx:items-baseline eggsx:gap-2.5'>
                                <Dot mood={one.status === 'done' ? 'good' : one.status === 'failed' ? 'bad' : 'quiet'} />
                                <span className='eggsx:min-w-0 eggsx:break-words'>{t(`history.${one.status}`, { from: one.from, to: one.to })}</span>
                            </p>
                            {one.note && one.status !== 'cancelled' && <Quiet className='eggsx:ms-[18px]'>{t(`why.${one.note}`)}</Quiet>}
                            {one.backup && <Quiet className='eggsx:ms-[18px] eggsx:break-words'>{t('done.backup', { name: one.backup })}</Quiet>}
                        </div>
                        <Quiet className='eggsx:flex eggsx:flex-wrap eggsx:gap-x-3'>
                            <bdi className='eggsx:break-all'>{one.by}</bdi>
                            <time dateTime={one.at} title={exactly(one.at, locale)}>
                                {ago(one.at, locale)}
                            </time>
                        </Quiet>
                    </li>
                ))}
            </ul>
            {all.length > 5 && (
                <button type='button' className='eggsx-link eggsx:mt-1' aria-expanded={open} onClick={() => setOpen(!open)}>
                    {t(open ? 'history.less' : 'history.more')}
                </button>
            )}
        </Card>
    );
}
