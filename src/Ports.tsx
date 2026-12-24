import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Button, Card, Input } from '@pterodactyl/sdk';
import { api, type Port, type PortsData } from './api';
import { Ask, Field, Quiet, Trouble, Waiting } from './parts';
import { listed, useWords } from './words';

export function Ports({ server }: { server: string }) {
    const { t, problem } = useWords();
    const client = useQueryClient();
    const [giving, setGiving] = useState<Port | null>(null);
    const { data, error, refetch } = useQuery({ queryKey: ['eggsx', server, 'ports'], queryFn: () => api.ports(server) });
    const again = () => {
        void refetch();
        void client.invalidateQueries({ queryKey: ['eggsx', server, 'page'] });
    };
    const give = useMutation({
        mutationFn: (port: number) => api.give(server, port),
        onSuccess: () => {
            setGiving(null);
            again();
        },
    });
    if (error) return <Trouble text={problem(error)} again={() => void refetch()} />;
    if (!data) return <Waiting />;
    return (
        <div className='eggsx-ports eggsx:flex eggsx:flex-col eggsx:gap-6'>
            <Card>
                <Quiet>{t('ports.about')}</Quiet>
                <ul className='eggsx:mt-2 eggsx:divide-y eggsx:divide-border'>
                    {data.ports.map((port) => (
                        <One key={port.id} port={port} data={data} server={server} onGive={() => setGiving(port)} />
                    ))}
                </ul>
            </Card>
            {data.asks && <More data={data} server={server} onDone={again} />}
            {giving && (
                <Ask
                    title={t('ports.ask', { port: String(giving.port) })}
                    text={t('ports.ask_text')}
                    yes={t('ports.give')}
                    busy={give.isPending}
                    error={give.error ? problem(give.error) : null}
                    onYes={() => give.mutate(giving.id)}
                    onClose={() => {
                        give.reset();
                        setGiving(null);
                    }}
                />
            )}
        </div>
    );
}

function One({ port, data, server, onGive }: { port: Port; data: PortsData; server: string; onGive: () => void }) {
    const { t, problem } = useWords();
    const [text, setText] = useState(port.notes ?? '');
    const [kept, setKept] = useState(port.notes ?? '');
    const save = useMutation({ mutationFn: () => api.note(server, port.id, text), onSuccess: () => setKept(text) });
    const number = String(port.port);
    return (
        <li className='eggsx-port eggsx:flex eggsx:flex-wrap eggsx:items-center eggsx:gap-x-4 eggsx:gap-y-2 eggsx:py-3.5' data-port={port.port}>
            <div className='eggsx:min-w-0 eggsx:basis-52'>
                <p dir='ltr' className='eggsx-port-number eggsx:text-start eggsx:font-medium eggsx:tabular-nums'>
                    <span className='eggsx:break-all'>{port.address}</span>
                    <wbr />
                    <span className='eggsx:whitespace-nowrap'>:{number}</span>
                </p>
                {(port.main || port.needed) && <Quiet>{t(port.main ? 'ports.main' : 'ports.needed')}</Quiet>}
            </div>
            <div className='eggsx:flex eggsx:min-w-0 eggsx:flex-1 eggsx:basis-56 eggsx:items-center eggsx:gap-2'>
                {data.can_note ? (
                    <form
                        className='eggsx:min-w-0 eggsx:flex-1'
                        onSubmit={(event) => {
                            event.preventDefault();
                            if (text !== kept) save.mutate();
                        }}
                    >
                        <Input className='eggsx:min-h-10' dir='auto' maxLength={255} aria-label={t('ports.note_for', { port: number })} placeholder={t('ports.note')} value={text} onChange={(event) => setText(event.target.value)} onBlur={() => text !== kept && save.mutate()} />
                        <p aria-live='polite' className='eggsx-error eggsx:text-sm'>
                            {save.error ? problem(save.error) : ''}
                        </p>
                    </form>
                ) : (
                    port.notes && <Quiet className='eggsx:break-words'>{port.notes}</Quiet>
                )}
            </div>
            {data.can_give && !port.main && !port.needed && (
                <Button className='eggsx-give eggsx:min-h-10' isSecondary color='grey' aria-label={t('ports.give_name', { port: number })} onClick={onGive}>
                    {t('ports.give')}
                </Button>
            )}
        </li>
    );
}

function More({ data, server, onDone }: { data: PortsData; server: string; onDone: () => void }) {
    const { t, locale, problem } = useWords();
    const [wish, setWish] = useState('');
    const port = /^\d{1,5}$/.test(wish.trim()) ? Number(wish.trim()) : null;
    const good = port !== null && port > 0 && port < 65536;
    const look = useQuery({ queryKey: ['eggsx', server, 'look', port], queryFn: () => api.look(server, port!), enabled: good && data.can_ask && data.left > 0, staleTime: 5000 });
    const ask = useMutation({
        mutationFn: () => api.ask(server, wish.trim() ? port : null),
        onSuccess: () => {
            setWish('');
            onDone();
        },
    });
    const bad = wish.trim() !== '' && !good;
    const taken = good && look.data?.free === false;
    const said = bad ? t('ports.bad') : taken ? [t('ports.taken', { port: String(port) }), look.data!.near.length ? t('ports.near', { ports: listed(look.data!.near.map(String), locale) }) : ''].join(' ') : good && look.data?.free ? t('ports.free', { port: String(port) }) : data.range ? t('ports.range', { range: data.range }) : t('ports.wish_help');
    const send = (event: FormEvent) => {
        event.preventDefault();
        if (!bad && !taken && !ask.isPending) ask.mutate();
    };
    return (
        <Card className='eggsx-more-ports' title={t('ports.more')}>
            {!data.can_ask ? (
                <Quiet>{t('ports.no_right')}</Quiet>
            ) : data.left < 1 ? (
                <Quiet>{t('ports.full', { count: data.limit })}</Quiet>
            ) : !data.free ? (
                <Quiet>{t('ports.none')}</Quiet>
            ) : (
                <form className='eggsx:flex eggsx:flex-wrap eggsx:items-start eggsx:gap-4' onSubmit={send}>
                    <div className='eggsx:min-w-0 eggsx:flex-1 eggsx:basis-60'>
                        <Field label={t('ports.wish')} help={said} error={bad || taken ? said : undefined}>
                            {(id, by) => <Input id={id} aria-describedby={by} className='eggsx:min-h-10' inputMode='numeric' autoComplete='off' placeholder={t('ports.any')} value={wish} onChange={(event) => setWish(event.target.value)} />}
                        </Field>
                    </div>
                    <Button type='submit' className='eggsx-ask-port eggsx:min-h-10 eggsx:sm:mt-[26px]' isLoading={ask.isPending} disabled={bad || taken}>
                        {t('ports.get')}
                    </Button>
                </form>
            )}
            {data.can_ask && data.left > 0 && data.free && <Quiet className='eggsx:mt-3'>{t('ports.left', { count: data.left })}</Quiet>}
            {ask.error && (
                <p role='alert' className='eggsx-error eggsx:mt-2 eggsx:text-sm'>
                    {problem(ask.error)}
                </p>
            )}
        </Card>
    );
}
