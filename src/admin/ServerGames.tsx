import { useQuery } from '@tanstack/react-query';
import { Select, Switch, type FormExtension } from '@pterodactyl/sdk';
import { Field } from '../parts';
import { useWords } from '../words';
import { GAMES, admin } from './api';

type Values = { closed: boolean | null; games: number[] | null };

/** On the page of a server: whether it may change its game, and to what. */
export const ServerGames: FormExtension<Values, 'admin.server'> = ({ field, mode }) => {
    const { t, silent, dir } = useWords();
    const { data } = useQuery({ queryKey: GAMES, queryFn: admin.games, staleTime: 60_000 });
    const closed = field('closed');
    const games = field('games');
    if (silent || (mode === 'create' && !data?.games.length)) return null;
    return (
        <div dir={dir} className='eggsx-root eggsx-server-games eggsx:flex eggsx:flex-col eggsx:gap-5'>
            <Switch checked={!closed.value} onChange={(on) => closed.setValue(!on)} label={t('of_server.open')} description={closed.error ?? t('of_server.open_help')} controlPosition='end' />
            {!closed.value && (
                <Field label={t('of_server.games')} help={t('of_server.games_help')} error={games.error}>
                    {(id, said) => <Select id={id} multiple aria-describedby={said} value={games.value ?? []} options={(data?.games ?? []).map((game) => ({ value: game.id, label: game.called }))} onChange={(all) => games.setValue(all.map(Number))} />}
                </Field>
            )}
        </div>
    );
};
