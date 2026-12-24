import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { ServerContentBlock, useCurrentServerRequired, type ViewComponent } from '@pterodactyl/sdk';
import { api, type Change } from './api';
import { Waiting } from './parts';
import { Progress } from './Progress';
import { useWords } from './words';

/** The notice of a server that installs: with a change of game behind it, the steps of that change. */
const Conflict: ViewComponent<'server.conflict'> = ({ model, Default, ...rest }) => (model.kind === 'installing' ? <Installing other={<Default {...rest} />} /> : <Default {...rest} />);
export default Conflict;

function Installing({ other }: { other: React.ReactNode }) {
    const { t, dir } = useWords();
    const { uuid } = useCurrentServerRequired().attributes;
    const { data, isPending, refetch } = useQuery({
        queryKey: ['eggsx', uuid, 'running'],
        queryFn: () => api.running(uuid),
        retry: false,
        refetchInterval: (query) => (query.state.data?.running ? 1500 : false),
    });
    const client = useQueryClient();
    // The steps stay until the panel knows the new state of the server, then this notice goes by itself.
    const [last, setLast] = useState<Change | null>(null);
    if (data?.running && data.running !== last) setLast(data.running);
    const shown = data?.running ?? last;
    // The panel asks for that state when an installer ends. A change that is undone ends later than its installer, so it is asked for here too.
    const over = !!data && !data.running;
    useEffect(() => {
        if (!over) return;
        const ask = () => void client.invalidateQueries({ predicate: (query) => query.queryKey[0] !== 'eggsx' });
        ask();
        const again = setInterval(ask, 5000);
        return () => clearInterval(again);
    }, [over, client]);
    if (isPending) return <Waiting />;
    if (!shown) return other;
    return (
        <ServerContentBlock title={t('title')}>
            <div dir={dir} className='eggsx-root'>
                <Progress change={shown} server={uuid} canSwitch={!over && !!data?.can_switch} onChange={() => void refetch()} />
            </div>
        </ServerContentBlock>
    );
}
