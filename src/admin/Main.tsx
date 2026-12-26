import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Dialog, Input, PageContentBlock, PageHeading, PanelLink, Select } from '@pterodactyl/sdk';
import { Picture } from '../Drawing';
import { Dot, Empty, Field, Panel, Quiet, Tabs, Trouble, Waiting } from '../parts';
import { ago, day, exactly, listed, megabytes, size, useWords } from '../words';
import { GAMES, admin, type AdminData, type AdminGame } from './api';
import { GameForm } from './GameForm';
import { useAddress } from '../step';
import { mark } from '../mark';

export default function Main() {
    const { t, dir } = useWords();
    const [asked, setTab] = useAddress('tab');
    const tab = asked === 'changes' || asked === 'kept' ? asked : 'offers';
    return (
        <PageContentBlock title={t('title')}>
            <div dir={dir} className='eggsx-root eggsx-admin'>
                <PageHeading title={t('title')} description={t('admin.about')} />
                <Tabs
                    all={[
                        { id: 'offers', name: t('admin.offers') },
                        { id: 'changes', name: t('admin.changes') },
                        { id: 'kept', name: t('admin.kept') },
                    ]}
                    now={tab}
                    label={t('title')}
                    onChange={setTab}
                />
                <div className='eggsx:mt-5'>
                    <Panel tab={tab}>{tab === 'offers' ? <Offers /> : tab === 'changes' ? <Changes /> : <KeptGames />}</Panel>
                </div>
            </div>
        </PageContentBlock>
    );
}

function Offers() {
    const { t, problem } = useWords();
    const client = useQueryClient();
    const [adding, setAdding] = useState(false);
    const [editing, setEditing] = useState<number | null>(null);
    const [search, setSearch] = useState('');
    const { data, error, refetch } = useQuery({ queryKey: GAMES, queryFn: admin.games });
    if (error) return <Trouble text={problem(error)} again={() => void refetch()} />;
    if (!data) return <Waiting />;
    const wanted = search.trim().toLowerCase();
    const found = data.games.filter((game) => !wanted || `${game.called} ${game.egg.name} ${game.kind ?? ''}`.toLowerCase().includes(wanted));
    const open = data.games.find((game) => game.id === editing);
    const put = (next: AdminData) => client.setQueryData(GAMES, next);
    return (
        <div className='eggsx-offers eggsx:flex eggsx:flex-col eggsx:gap-5'>
            {(window as unknown as { SiteConfiguration?: { extensions?: { id: string }[] } }).SiteConfiguration?.extensions?.some((one) => one.id === 'plans') && <Quiet>{t('admin.plans')}</Quiet>}
            {data.games.length > 0 && (
                <div className='eggsx:flex eggsx:flex-wrap eggsx:items-center eggsx:gap-3'>
                    <div className='eggsx:min-w-0 eggsx:flex-1 eggsx:basis-56'>{data.games.length > 6 && <Input type='search' className='eggsx:min-h-10' aria-label={t('search')} placeholder={t('search')} value={search} onChange={(event) => setSearch(event.target.value)} />}</div>
                    <Button className='eggsx:min-h-10' onClick={() => setAdding(true)}>
                        {t('admin.add')}
                    </Button>
                </div>
            )}
            <Card>
                {data.games.length === 0 ? (
                    <>
                        <Empty title={t('admin.none')} text={t('admin.none_text')} />
                        <div className='eggsx:flex eggsx:justify-center eggsx:pb-8'>
                            <Button className='eggsx:min-h-10' onClick={() => setAdding(true)}>
                                {t('admin.add')}
                            </Button>
                        </div>
                    </>
                ) : found.length === 0 ? (
                    <Empty title={t('nothing', { text: search.trim() })} />
                ) : (
                    <ul className='eggsx:divide-y eggsx:divide-border'>
                        {found.map((game) => (
                            <Row key={game.id} game={game} onEdit={() => setEditing(game.id)} />
                        ))}
                    </ul>
                )}
            </Card>
            {adding && (
                <Add
                    data={data}
                    onClose={() => setAdding(false)}
                    onDone={(next, first) => {
                        put(next);
                        setAdding(false);
                        // One game is dressed right away; of many the list shows what is still to do.
                        if (first !== null) setEditing(next.games.find((game) => game.egg.id === first)?.id ?? null);
                    }}
                />
            )}
            {open && (
                <GameForm
                    key={open.id}
                    game={open}
                    data={data}
                    onClose={() => setEditing(null)}
                    onChange={(game) => put({ ...data, games: data.games.map((one) => (one.id === game.id ? game : one)) })}
                    onRemoved={(next) => {
                        put(next);
                        setEditing(null);
                    }}
                />
            )}
        </div>
    );
}

function Row({ game, onEdit }: { game: AdminGame; onEdit: () => void }) {
    const { t, locale } = useWords();
    const facts = [game.memory > 0 && t('needs.memory', { size: megabytes(game.memory, locale) }), game.disk > 0 && t('needs.disk', { size: megabytes(game.disk, locale) }), game.ports.length > 0 && t('needs.ports', { count: game.ports.length })].filter((one) => typeof one === 'string');
    return (
        <li className='eggsx-offer eggsx:flex eggsx:flex-wrap eggsx:items-center eggsx:gap-x-4 eggsx:gap-y-3 eggsx:py-4' data-game={game.id}>
            <Picture of={game} className='eggsx:aspect-video eggsx:w-24 eggsx:shrink-0 eggsx:rounded-md' />
            <div className='eggsx:min-w-0 eggsx:flex-1 eggsx:basis-44'>
                <p className='eggsx:font-medium eggsx:break-words'>
                    <bdi>{game.called}</bdi>
                </p>
                <Quiet className='eggsx:flex eggsx:flex-wrap eggsx:gap-x-4 eggsx:break-words'>
                    {game.called !== game.egg.name && <bdi>{t('admin.egg', { name: game.egg.name })}</bdi>}
                    {game.kind && <bdi>{game.kind}</bdi>}
                    {facts.map((fact) => (
                        <span key={fact}>{fact}</span>
                    ))}
                </Quiet>
                {game.missing.length > 0 && <p className='eggsx-error eggsx:text-sm eggsx:break-words'>{t('admin.missing', { names: listed(game.missing, locale) })}</p>}
            </div>
            <p className='eggsx:flex eggsx:items-center eggsx:gap-2.5 eggsx:text-sm'>
                <Dot mood={game.shown ? (game.missing.length ? 'bad' : 'good') : 'quiet'} />
                {t(game.shown ? 'admin.shown' : 'admin.not_shown')}
            </p>
            <Button className='eggsx-edit eggsx:min-h-10' isSecondary aria-label={t('admin.edit_name', { name: game.called })} onClick={onEdit}>
                {t('admin.edit')}
            </Button>
        </li>
    );
}

function Add({ data, onClose, onDone }: { data: AdminData; onClose: () => void; onDone: (next: AdminData, first: number | null) => void }) {
    const { t, dir, problem } = useWords();
    const [eggs, setEggs] = useState<number[]>([]);
    const [pressed, setPressed] = useState(false);
    const add = useMutation({ mutationFn: () => admin.add(eggs), onSuccess: (next) => onDone(next, eggs.length === 1 ? eggs[0]! : null) });
    const left = data.eggs.filter((egg) => !egg.offered);
    return (
        <Dialog open onClose={onClose} title={t('admin.add')}>
            <div ref={mark} dir={dir} className='eggsx-dialog'>
                <Field label={t('admin.eggs')} help={t('admin.eggs_help')} error={pressed && !eggs.length ? t('wrong.eggs') : undefined}>
                    {(id, said) => <Select id={id} multiple aria-describedby={said} value={eggs} options={left.map((egg) => ({ value: egg.id, label: egg.name }))} emptyMessage={t('admin.eggs_none')} onChange={(all) => setEggs(all.map(Number))} />}
                </Field>
                {add.error && (
                    <p role='alert' className='eggsx-error eggsx:mt-3 eggsx:text-sm'>
                        {problem(add.error)}
                    </p>
                )}
            </div>
            <Dialog.Footer>
                <Button className='eggsx:min-h-10' isSecondary color='grey' onClick={onClose}>
                    {t('close')}
                </Button>
                <Button className='eggsx:min-h-10' isLoading={add.isPending} onClick={() => (eggs.length ? add.mutate() : setPressed(true))}>
                    {t('admin.add_yes')}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}

/** Every game that waits on a server, with its place: it stays there when this extension goes. */
function KeptGames() {
    const { t, locale, problem } = useWords();
    const { data, error, refetch } = useQuery({ queryKey: ['eggsx', 'admin', 'kept'], queryFn: admin.kept });
    if (error) return <Trouble text={problem(error)} again={() => void refetch()} />;
    if (!data) return <Waiting />;
    if (data.length === 0) return <Card><Empty title={t('admin.no_kept')} /></Card>;
    return (
        <Card>
            <Quiet>{t('admin.kept_text')}</Quiet>
            <ul className='eggsx-places eggsx:mt-2 eggsx:divide-y eggsx:divide-border'>
                {data.map((one) => (
                    <li key={one.id} className='eggsx-entry eggsx:flex eggsx:flex-wrap eggsx:items-baseline eggsx:justify-between eggsx:gap-x-6 eggsx:gap-y-1 eggsx:py-3.5'>
                        <div className='eggsx:min-w-0 eggsx:flex-1 eggsx:basis-72'>
                            <p className='eggsx:break-words'>
                                <PanelLink className='eggsx-link eggsx-link-inline' destination={{ to: '/panel/servers/$id', params: { id: String(one.server.id) } }}>
                                    <bdi>{one.server.name}</bdi>
                                </PanelLink>
                                : <bdi>{one.name}</bdi>
                            </p>
                            <Quiet className='eggsx:flex eggsx:flex-wrap eggsx:gap-x-3'>
                                <bdi>{one.node}</bdi>
                                <bdi dir='ltr' className='eggsx-place eggsx:font-mono eggsx:break-all'>
                                    {one.folder}
                                </bdi>
                            </Quiet>
                        </div>
                        <Quiet className='eggsx:flex eggsx:flex-wrap eggsx:gap-x-3'>
                            {one.size !== null && <bdi>{size(one.size, locale)}</bdi>}
                            {one.at && (
                                <time dateTime={one.at} title={exactly(one.at, locale)}>
                                    {day(one.at, locale)}
                                </time>
                            )}
                        </Quiet>
                    </li>
                ))}
            </ul>
        </Card>
    );
}

function Changes() {
    const { t, locale, problem } = useWords();
    const { data, error, refetch } = useQuery({ queryKey: ['eggsx', 'admin', 'changes'], queryFn: admin.changes, refetchInterval: (query) => (query.state.data?.some((one) => one.status === 'running') ? 3000 : false) });
    const release = useMutation({ mutationFn: admin.release, onSettled: () => void refetch() });
    if (error) return <Trouble text={problem(error)} again={() => void refetch()} />;
    if (!data) return <Waiting />;
    return (
        <Card>
            {data.some((one) => one.status === 'running') && <Quiet className='eggsx-running eggsx:mb-2 eggsx:border-b eggsx:border-border eggsx:pb-4'>{t('admin.running')}</Quiet>}
            {data.length === 0 ? (
                <Empty title={t('admin.no_changes')} />
            ) : (
                <ul className='eggsx:divide-y eggsx:divide-border'>
                    {data.map((one) => (
                        <li key={one.id} className='eggsx-entry eggsx:flex eggsx:flex-wrap eggsx:items-baseline eggsx:justify-between eggsx:gap-x-6 eggsx:gap-y-1 eggsx:py-3.5'>
                            <div className='eggsx:min-w-0 eggsx:flex-1 eggsx:basis-72'>
                                <p className='eggsx:flex eggsx:items-baseline eggsx:gap-2.5'>
                                    <Dot mood={one.status === 'done' ? 'good' : one.status === 'failed' ? 'bad' : one.status === 'running' ? 'now' : 'quiet'} />
                                    <span className='eggsx:min-w-0 eggsx:break-words'>
                                        <PanelLink className='eggsx-link eggsx-link-inline' destination={{ to: '/panel/servers/$id', params: { id: String(one.server.id) } }}>
                                            <bdi>{one.server.name}</bdi>
                                        </PanelLink>
                                        : {t(`history.${one.status}`, { from: one.from, to: one.to })}
                                    </span>
                                </p>
                                {one.status === 'running' && <Quiet className='eggsx:ms-[18px]'>{t(one.undoing ? 'progress.returning' : `steps.${one.step}`)}</Quiet>}
                                {one.note && one.status !== 'cancelled' && <Quiet className='eggsx:ms-[18px]'>{t(`why.${one.note}`)}</Quiet>}
                                {one.stuck && (
                                    <div className='eggsx:ms-[18px] eggsx:mt-2'>
                                        <p className='eggsx:text-sm'>{t('admin.stuck')}</p>
                                        <Button className='eggsx:mt-2 eggsx:min-h-10' isSecondary isLoading={release.isPending} onClick={() => release.mutate(one.id)}>
                                            {t('admin.release')}
                                        </Button>
                                    </div>
                                )}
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
            )}
        </Card>
    );
}
