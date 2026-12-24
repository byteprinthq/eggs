import { useMemo, useState } from 'react';
import { Button, Card, Input, PanelLink } from '@pterodactyl/sdk';
import type { Game, PageData, Target } from './api';
import { Picture } from './Drawing';
import { Dot, Empty, Quiet } from './parts';
import { clock, megabytes, useWords } from './words';

/** From so many on a search is quicker than looking. */
const MANY = 7;
/** From so many on every group gets a heading of its own; with fewer, half of the page would be empty. */
const GROUPED = 13;

export function Games({ data, id, onChoose, onYours }: { data: PageData; id: string; onChoose: (target: Target) => void; onYours: () => void }) {
    const { t, locale } = useWords();
    const [search, setSearch] = useState('');
    const [kind, setKind] = useState<string | null>(null);
    const kinds = useMemo(() => [...new Set(data.games.map((game) => game.kind).filter((one) => one !== null))].sort((a, b) => a.localeCompare(b, locale)), [data.games, locale]);
    const wanted = search.trim().toLocaleLowerCase(locale);
    const found = data.games.filter((game) => (!kind || game.kind === kind) && (!wanted || `${game.name} ${game.text ?? ''} ${game.kind ?? ''}`.toLocaleLowerCase(locale).includes(wanted)));
    // Games without a group stand last.
    const groups = (data.games.length >= GROUPED ? [...kinds, null].map((one) => ({ kind: one, games: found.filter((game) => game.kind === one) })) : [{ kind: null, games: found }]).filter((group) => group.games.length > 0);

    if (data.barred === 'closed') return <Bare title={t('barred.closed')} />;
    if (!data.games.length) return <Bare title={t('none.title')} text={t('none.text')} />;
    return (
        <div className='eggsx-games eggsx:flex eggsx:flex-col eggsx:gap-6'>
            {data.barred === 'subusers' ? <Quiet>{t('barred.subusers')}</Quiet> : !data.can_switch ? <Quiet>{t('barred.right')}</Quiet> : data.left_today === 0 ? <Quiet>{t('stops.today', { count: data.per_day, when: clock(data.again, locale) })}</Quiet> : null}
            {data.left_today !== null && data.can_switch && <Quiet>{t('left_today', { left: data.left_today, count: data.per_day })}</Quiet>}
            {(data.games.length >= MANY || kinds.length > 1) && (
                <div className='eggsx:flex eggsx:flex-wrap eggsx:items-center eggsx:gap-3'>
                    {data.games.length >= MANY && (
                        <div className='eggsx:min-w-0 eggsx:flex-1 eggsx:basis-56'>
                            <Input type='search' className='eggsx:min-h-10' aria-label={t('search')} placeholder={t('search')} value={search} onChange={(event) => setSearch(event.target.value)} />
                        </div>
                    )}
                    {kinds.length > 1 && (
                        <div role='group' aria-label={t('groups')} className='eggsx-kinds eggsx:flex eggsx:flex-wrap eggsx:gap-2'>
                            {[null, ...kinds].map((one) => (
                                <button key={one ?? ''} type='button' aria-pressed={kind === one} className='eggsx-kind' onClick={() => setKind(one)}>
                                    {one ?? t('all')}
                                </button>
                            ))}
                        </div>
                    )}
                </div>
            )}
            {groups.length === 0 && <Empty title={t('nothing', { text: search.trim() })} />}
            {groups.map((group) => (
                <section key={group.kind ?? ''} className='eggsx-group'>
                    {(group.kind || groups.length > 1) && <h2 className='eggsx-group-name eggsx:mb-3 eggsx:text-base eggsx:font-semibold'>{group.kind ?? t('others')}</h2>}
                    <ul className='eggsx-cards'>
                        {group.games.map((game) => (
                            <One key={game.id} game={game} data={data} id={id} onChoose={() => onChoose({ game: game.id })} onYours={onYours} />
                        ))}
                    </ul>
                </section>
            ))}
        </div>
    );
}

function One({ game, data, id, onChoose, onYours }: { game: Game; data: PageData; id: string; onChoose: () => void; onYours: () => void }) {
    const { t, locale } = useWords();
    const fits = game.fits.memory && game.fits.disk && game.fits.ports;
    const has = (mb: number) => (mb === 0 ? t('unlimited') : megabytes(mb, locale));
    const needs = [
        game.memory > 0 && { id: 'memory', good: game.fits.memory, text: t(game.fits.memory ? 'needs.memory' : 'needs.memory_short', { size: megabytes(game.memory, locale), has: has(data.server.memory) }) },
        game.disk > 0 && { id: 'disk', good: game.fits.disk, text: t(game.fits.disk ? 'needs.disk' : 'needs.disk_short', { size: megabytes(game.disk, locale), has: has(data.server.disk) }) },
        game.ports > 0 && { id: 'ports', good: game.fits.ports, text: t(game.fits.ports ? 'needs.ports' : 'needs.ports_short', { count: game.ports }) },
    ].filter((one) => one !== false);
    return (
        <li className='eggsx-card eggsx:flex eggsx:flex-col eggsx:overflow-hidden eggsx:rounded-xl eggsx:border eggsx:border-border' data-game={game.id}>
            <Picture of={game} className='eggsx:aspect-video eggsx:w-full' />
            <div className='eggsx-card-body eggsx:flex eggsx:flex-1 eggsx:flex-col eggsx:p-4'>
                <h3 className='eggsx-card-name eggsx:font-semibold eggsx:break-words'>
                    <bdi>{game.name}</bdi>
                </h3>
                {game.text && <Quiet className='eggsx:mt-1 eggsx:break-words'><bdi>{game.text}</bdi></Quiet>}
                {needs.length > 0 && (
                    <ul className='eggsx-needs eggsx:mt-3 eggsx:space-y-1 eggsx:text-sm'>
                        {needs.map((need) => (
                            <li key={need.id} className='eggsx:flex eggsx:items-baseline eggsx:gap-2.5'>
                                <Dot mood={need.good ? 'good' : 'bad'} />
                                <span className='eggsx:min-w-0'>{need.text}</span>
                            </li>
                        ))}
                    </ul>
                )}
                {game.same && (
                    <Quiet className='eggsx-same eggsx:mt-3'>
                        {t(data.versions ? 'same.versions' : 'same.text')}{' '}
                        {data.versions && (
                            <PanelLink className='eggsx-link eggsx-link-inline' destination={{ extension: 'versions', screen: 'main', params: { id } }}>
                                {t('same.link')}
                            </PanelLink>
                        )}
                    </Quiet>
                )}
                {game.kept !== null && (
                    <Quiet className='eggsx:mt-3'>
                        {t('kept_already')}{' '}
                        <button type='button' className='eggsx-link eggsx-link-inline' onClick={onYours}>
                            {t('tabs.yours')}
                        </button>
                    </Quiet>
                )}
                {data.can_switch && (
                    <Button className='eggsx-choose eggsx:mt-auto eggsx:min-h-10 eggsx:w-full' isSecondary disabled={!fits || data.left_today === 0} aria-label={t('choose_name', { name: game.name })} onClick={onChoose}>
                        {t('choose')}
                    </Button>
                )}
            </div>
        </li>
    );
}

const Bare = (words: { title: string; text?: string }) => (
    <Card>
        <Empty {...words} />
    </Card>
);
