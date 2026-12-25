import { useEffect, useState } from 'react';
import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query';
import { Card, PageHeading, ServerContentBlock, useCurrentServerRequired } from '@pterodactyl/sdk';
import { api, type Change, type Target } from './api';
import { Picture } from './Drawing';
import { Games } from './Games';
import { Panel, Quiet, Tabs, Trouble, Waiting, type Tab } from './parts';
import { Ports } from './Ports';
import { Outcome, Progress } from './Progress';
import { Summary } from './Summary';
import { useWords } from './words';
import { Yours } from './Yours';
import { useAddress } from './step';

type Place = 'games' | 'yours' | 'ports';

export default function Page() {
    const { t, silent, dir, problem } = useWords();
    const server = useCurrentServerRequired().attributes;
    const client = useQueryClient();
    const [asked, setPlace] = useAddress('tab');
    const [target, setTarget] = useState<Target | null>(null);
    const page = useQuery({
        queryKey: ['eggsx', server.uuid, 'page'],
        queryFn: () => api.page(server.uuid),
        placeholderData: keepPreviousData,
        // Files that are being deleted disappear from the list by themselves.
        refetchInterval: (query) => (query.state.data?.kept.some((one) => one.leaving) ? 4000 : false),
    });
    const { data } = page;
    const live = useQuery({
        queryKey: ['eggsx', server.uuid, 'running'],
        queryFn: () => api.running(server.uuid),
        enabled: !!data?.running,
        refetchInterval: 1500,
    });
    const over = !!data?.running && !!live.data && live.data.running === null;
    // The end is known before the new state of the server is. Until that is here the steps stay, or the page would name the game before.
    const [last, setLast] = useState<Change | null>(null);
    if (live.data?.running && live.data.running !== last) setLast(live.data.running);
    const running = data?.running ? (over ? (last?.id === data.running.id ? last : data.running) : (live.data?.running ?? data.running)) : null;
    useEffect(() => {
        // Egg, start command, ports: half of what the panel knows about the server is new.
        if (over) void client.invalidateQueries().then(() => client.removeQueries({ queryKey: ['eggsx', server.uuid, 'running'] }));
    }, [over, client, server.uuid]);

    const tabs: Tab<Place>[] = [{ id: 'games', name: t('tabs.games') }, { id: 'yours', name: t('tabs.yours'), count: data?.kept.length }, ...(data?.can_ports ? [{ id: 'ports' as const, name: t('tabs.ports') }] : [])];

    const place = tabs.find((one) => one.id === asked)?.id ?? 'games';

    return (
        <ServerContentBlock title={t('title')}>
            <div dir={dir} className='eggsx-root'>
                <PageHeading title={t('title')} description={t('about')} />
                {!data || silent ? (
                    page.error && !silent ? (
                        <Trouble text={problem(page.error)} again={() => void page.refetch()} />
                    ) : (
                        <Waiting />
                    )
                ) : (
                    <div className='eggsx-page eggsx:flex eggsx:flex-col eggsx:gap-6'>
                        {running ? (
                            <Progress change={running} server={server.uuid} canSwitch={data.can_switch} onChange={() => void live.refetch()} />
                        ) : (
                            <>
                                {data.history[0] && <Outcome key={data.history[0].id} change={data.history[0]} waits={data.kept.some((one) => !one.leaving && one.name === data.history[0]!.from)} id={server.identifier} />}
                                <Card className='eggsx-now'>
                                    <div className='eggsx:flex eggsx:items-center eggsx:gap-4'>
                                        <Picture of={data.now} className='eggsx:aspect-video eggsx:w-28 eggsx:shrink-0 eggsx:rounded-lg' />
                                        <div className='eggsx:min-w-0'>
                                            <Quiet>{t('now')}</Quiet>
                                            <p className='eggsx-now-name eggsx:text-xl eggsx:font-semibold eggsx:break-words'>
                                                <bdi>{data.now.name}</bdi>
                                            </p>
                                        </div>
                                    </div>
                                </Card>
                                <Tabs all={tabs} now={place} label={t('title')} onChange={setPlace} />
                                <Panel tab={place}>
                                    {place === 'games' && <Games data={data} id={server.identifier} onChoose={setTarget} onYours={() => setPlace('yours')} />}
                                    {place === 'yours' && <Yours data={data} server={server.uuid} onBack={(kept) => setTarget({ kept })} onChange={() => void page.refetch()} />}
                                    {place === 'ports' && <Ports server={server.uuid} />}
                                </Panel>
                            </>
                        )}
                    </div>
                )}
                {target && (
                    <Summary
                        target={target}
                        server={server.uuid}
                        onClose={() => setTarget(null)}
                        onStarted={() => {
                            setTarget(null);
                            void page.refetch();
                        }}
                    />
                )}
            </div>
        </ServerContentBlock>
    );
}
