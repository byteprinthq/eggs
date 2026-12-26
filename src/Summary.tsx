import { useState, type ReactNode } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Button, Checkbox, Dialog, Input, NumberInput, Select, Switch } from '@pterodactyl/sdk';
import { api, fieldsOf, stopOf, type Files, type Plan, type Target, type Variable } from './api';
import { Picture } from './Drawing';
import { Choice, Field, Quiet, Trouble, Waiting } from './parts';
import { clock, listed, megabytes, size, useWords } from './words';
import { mark } from './mark';

interface Props {
    target: Target;
    server: string;
    onClose: () => void;
    onStarted: () => void;
}

/** Everything that will happen, before anything happens. */
export function Summary({ target, server, onClose, onStarted }: Props) {
    const { t, dir, locale, problem } = useWords();
    const [picked, setPicked] = useState<Files | null>(null);
    const [sure, setSure] = useState(false);
    const [trust, setTrust] = useState(false);
    const [start, setStart] = useState(true);
    const [install, setInstall] = useState(true);
    const [image, setImage] = useState<string | null>(null);
    const [values, setValues] = useState<Record<string, string>>({});
    const plan = useQuery({ queryKey: ['eggsx', server, 'plan', target], queryFn: () => api.plan(server, target), gcTime: 0, staleTime: 0, retry: false, refetchOnWindowFocus: false });
    const data = plan.data;
    // Keeping comes first; when it cannot be, somebody has to choose. Nothing is deleted because of a default.
    const files = picked ?? (data?.files.keep === null ? 'keep' : null);
    const back = 'kept' in target;
    const go = useMutation({
        mutationFn: () => api.start(server, target, { files: files!, sure, start: start && !!data?.can_start, ...(trust && data?.found ? { trust: data.found.mark } : {}), ...(back ? {} : { variables: values, ...(image ? { image } : {}), ...(data?.install === 'person' ? { install } : {}) }) }),
        onSuccess: onStarted,
        // Something in the folder has changed since the summary: it is shown anew and asked for again.
        onError: (error) => {
            if (stopOf(error) !== 'changed') return;
            setTrust(false);
            void plan.refetch();
        },
    });
    const wrong = fieldsOf(go.error);
    const busy = go.isPending;
    const blocked = !!data && (data.stops.length > 0 || data.rights.length > 0 || Object.values(data.files).every((why) => why !== null));
    const asked = data?.variables.filter((one) => one.asked) ?? [];
    const more = data?.variables.filter((one) => !one.asked) ?? [];
    const change = (key: string, value: string) => setValues((all) => ({ ...all, [key]: value }));
    const field = (one: Variable) => <Value key={one.key} of={one} value={values[one.key]} error={wrong[`variables.${one.key}`]} onChange={(value) => change(one.key, value)} />;

    return (
        <Dialog open onClose={busy ? () => undefined : onClose} title={data ? t(back ? 'plan.back' : 'plan.title', { name: data.to.name }) : t('plan.looking')}>
            <div ref={mark} dir={dir} className='eggsx-dialog'>
                {plan.error ? (
                    <Trouble text={problem(plan.error)} again={() => void plan.refetch()} />
                ) : !data ? (
                    <Waiting />
                ) : (
                    <div className='eggsx-plan eggsx:flex eggsx:flex-col eggsx:gap-5'>
                        <div className='eggsx-from-to eggsx:grid eggsx:grid-cols-2 eggsx:gap-3'>
                            <div className='eggsx:min-w-0'>
                                <Quiet>{t('plan.now')}</Quiet>
                                <p className='eggsx:font-medium eggsx:break-words'>
                                    <bdi>{data.from}</bdi>
                                </p>
                            </div>
                            <div className='eggsx:flex eggsx:min-w-0 eggsx:items-center eggsx:gap-3'>
                                <Picture of={data.to} className='eggsx:aspect-video eggsx:w-20 eggsx:shrink-0 eggsx:rounded-md eggsx:max-sm:hidden' />
                                <div className='eggsx:min-w-0'>
                                    <Quiet>{t('plan.then')}</Quiet>
                                    <p className='eggsx:font-medium eggsx:break-words'>
                                        <bdi>{data.to.name}</bdi>
                                    </p>
                                </div>
                            </div>
                        </div>
                        {blocked ? (
                            <Stops plan={data} />
                        ) : (
                            <>
                                {data.found && (
                                    <div className='eggsx-found eggsx:rounded-lg eggsx:border eggsx:px-4 eggsx:py-3'>
                                        <p className='eggsx:font-medium'>{t('found.title')}</p>
                                        <Quiet className='eggsx:mt-1'>{t('found.text')}</Quiet>
                                        <ul className='eggsx:mt-2 eggsx:space-y-1 eggsx:text-sm eggsx:break-all'>
                                            {(['missing', 'added', 'changed'] as const).map((one) => data.found![one].length > 0 && <li key={one}>{t(`found.${one}`, { names: listed(data.found![one], locale) })}</li>)}
                                            {data.found.more > 0 && <li>{t('found.more', { count: data.found.more })}</li>}
                                        </ul>
                                        <label className='eggsx-trust eggsx:mt-3 eggsx:flex eggsx:min-h-10 eggsx:cursor-pointer eggsx:items-center eggsx:gap-3 eggsx:text-sm'>
                                            <Checkbox checked={trust} disabled={busy} onChange={setTrust} />
                                            {t('found.yes')}
                                        </label>
                                    </div>
                                )}
                                <fieldset className='eggsx-files'>
                                    <legend className='eggsx:mb-2 eggsx:text-sm eggsx:font-medium'>{t('files.title', { name: data.from })}</legend>
                                    <div className='eggsx:flex eggsx:flex-col eggsx:gap-2'>
                                        {(['keep', 'backup', 'empty'] as const).map((one) => (
                                            <Choice
                                                key={one}
                                                name='eggsx-files'
                                                checked={files === one}
                                                disabled={data.files[one] !== null || busy}
                                                title={t(`files.${one}`)}
                                                text={data.files[one] ? t(`files.why_${data.files[one]}`, { count: data.keep }) : data.disk.now === null ? t(`files.${one}_plain`) : t(`files.${one}_text`, { size: size(data.disk.now, locale) })}
                                                onChange={() => {
                                                    setPicked(one);
                                                    setSure(false);
                                                }}
                                            />
                                        ))}
                                    </div>
                                    {files === 'empty' && (
                                        <label className='eggsx-sure eggsx-rise eggsx:mt-3 eggsx:flex eggsx:min-h-10 eggsx:cursor-pointer eggsx:items-start eggsx:gap-3'>
                                            <Checkbox className='eggsx:mt-0.5' checked={sure} disabled={busy} onChange={setSure} />
                                            <span className='eggsx:text-sm'>{t(back ? 'files.sure_back' : 'files.sure', { name: data.from })}</span>
                                        </label>
                                    )}
                                </fieldset>
                                {(asked.length > 0 || data.images.length > 1 || more.length > 0) && (
                                    <div className='eggsx-values eggsx:flex eggsx:flex-col eggsx:gap-4'>
                                        {asked.map(field)}
                                        {(more.length > 0 || data.images.length > 1) && (
                                            <details className='eggsx-more' open={more.some((one) => wrong[`variables.${one.key}`]) || undefined}>
                                                <summary className='eggsx-link'>{t('values.more')}</summary>
                                                <div className='eggsx:mt-3 eggsx:flex eggsx:flex-col eggsx:gap-4'>
                                                    {data.images.length > 1 && (
                                                        <Field label={t('values.image')} help={t('values.image_help')}>
                                                            {(id, said) => <Select id={id} aria-describedby={said} value={image ?? data.images[0]!} options={data.images.map((one) => ({ value: one, label: one }))} onChange={(value) => setImage(String(value))} />}
                                                        </Field>
                                                    )}
                                                    {more.map(field)}
                                                </div>
                                            </details>
                                        )}
                                    </div>
                                )}
                                <dl className='eggsx-facts eggsx:divide-y eggsx:divide-border eggsx:border-t eggsx:border-border'>
                                    {(data.ports.use.length > 0 || data.ports.back.length > 0) && (
                                        <Fact name={t('plan.ports')}>
                                            {data.ports.use.map((port) => (
                                                <p key={port.port}>
                                                    <bdi>{port.name}</bdi>: <bdi className='eggsx:tabular-nums'>{port.port}</bdi>
                                                    {port.new && <span className='eggsx-quiet'> ({t('plan.port_new')})</span>}
                                                </p>
                                            ))}
                                            {data.ports.back.length > 0 && <p>{t('plan.ports_back', { ports: listed(data.ports.back.map(String), locale) })}</p>}
                                        </Fact>
                                    )}
                                    {data.disk.limit > 0 && <Fact name={t('plan.disk')}>{t('plan.disk_text', { used: data.disk.used === null ? t('plan.disk_unknown') : size(data.disk.used, locale), limit: megabytes(data.disk.limit / 1048576, locale) })}</Fact>}
                                    {data.schedules > 0 && <Fact name={t('plan.schedules')}>{t('plan.schedules_text', { count: data.schedules })}</Fact>}
                                    {data.stays.length > 0 && <Fact name={t('plan.stays')}>{t('plan.stays_text', { name: data.from, folders: listed(data.stays, locale) })}</Fact>}
                                    {data.replaced.length > 0 && (
                                        <Fact name={t('plan.setup')}>
                                            {data.replaced.map((one) => (
                                                <p key={one}>{t(`plan.replaced_${one}`)}</p>
                                            ))}
                                        </Fact>
                                    )}
                                    <Fact name={t('plan.server')}>
                                        {t(data.running ? 'plan.stops' : 'plan.is_off')} {t(back ? 'plan.quick' : data.install === 'never' || (data.install === 'person' && !install) ? 'plan.no_install' : 'plan.installs')}
                                    </Fact>
                                </dl>
                                {!back && data.install === 'person' && <Switch className='eggsx-start' checked={install} disabled={busy} onChange={setInstall} label={t('plan.install')} description={t('plan.install_about')} controlPosition='end' />}
                                {data.can_start && <Switch className='eggsx-start' checked={start} disabled={busy} onChange={setStart} label={t('plan.start')} controlPosition='end' />}
                                {go.error && (
                                    <p role='alert' className='eggsx-error eggsx:text-sm'>
                                        {Object.keys(wrong).length ? t('values.wrong') : problem(go.error)}
                                    </p>
                                )}
                            </>
                        )}
                    </div>
                )}
            </div>
            <Dialog.Footer>
                <Button className='eggsx:min-h-10' isSecondary color='grey' disabled={busy} onClick={onClose}>
                    {t('close')}
                </Button>
                {data && !blocked && (
                    <Button className='eggsx-go eggsx:min-h-10' isLoading={busy} disabled={!files || (files === 'empty' && !sure) || (!!data.found && !trust)} onClick={() => go.mutate()}>
                        {t(back ? 'plan.go_back' : 'plan.go', { name: data.to.name })}
                    </Button>
                )}
            </Dialog.Footer>
        </Dialog>
    );
}

function Stops({ plan }: { plan: Plan }) {
    const { t, locale } = useWords();
    const none = plan.stops.length === 0 && plan.rights.length === 0;
    return (
        <div role='alert' className='eggsx-stops eggsx:rounded-lg eggsx:border eggsx:px-4 eggsx:py-3'>
            <p className='eggsx:font-medium'>{t('plan.stopped')}</p>
            <ul className='eggsx:mt-1 eggsx:space-y-1 eggsx:text-sm'>
                {plan.stops.map((stop) => (
                    <li key={stop}>{t(`stops.${stop}`, { count: plan.per_day, when: clock(stop === 'wait' ? plan.wait : plan.again, locale) })}</li>
                ))}
                {plan.rights.length > 0 && <li>{t('plan.rights', { rights: listed(plan.rights.map((right) => t(`rights.${right.replace(/[.-]/g, '_')}`)), locale) })}</li>}
                {none && [...new Set(Object.values(plan.files))].map((why) => <li key={why}>{t(`files.why_${why}`, { count: plan.keep })}</li>)}
            </ul>
        </div>
    );
}

function Value({ of, value, error: rule, onChange }: { of: Variable; value: string | undefined; error?: string; onChange: (value: string) => void }) {
    const { t } = useWords();
    const now = value ?? of.value;
    const error = !rule ? undefined : rule === 'required' || now === '' ? t('values.required') : of.min !== null && of.max !== null ? (of.kind === 'number' ? t('values.between', { min: of.min, max: of.max }) : t('values.refused')) : t('values.refused');
    if (of.kind === 'switch') return <Switch className='eggsx-value' checked={['1', 'true', 'on'].includes(now)} label={of.name} description={error ?? `\u2068${of.about}\u2069`} controlPosition='end' onChange={(on) => onChange(on ? '1' : '0')} />;
    return (
        <Field label={of.name} help={of.secret && of.set ? t('values.set') : of.about && <bdi>{of.about}</bdi>} error={error}>
            {(id, said) =>
                of.kind === 'choice' ? (
                    <Select id={id} aria-describedby={said} hasError={!!error} value={now} options={of.options.map((one) => ({ value: one, label: one }))} onChange={(next) => onChange(String(next))} />
                ) : of.kind === 'number' ? (
                    <NumberInput id={id} aria-describedby={said} $hasError={!!error} className='eggsx:min-h-10' value={now === '' ? null : Number(now)} format={{ useGrouping: false }} onValueChange={(next) => onChange(next === null ? '' : String(next))} />
                ) : (
                    <Input id={id} aria-describedby={said} $hasError={!!error} className='eggsx:min-h-10' dir='auto' type={of.secret ? 'password' : 'text'} autoComplete={of.secret ? 'new-password' : 'off'} value={now} onChange={(event) => onChange(event.target.value)} />
                )
            }
        </Field>
    );
}

function Fact({ name, children }: { name: string; children: ReactNode }) {
    return (
        <div className='eggsx-fact eggsx:grid eggsx:gap-x-4 eggsx:gap-y-0.5 eggsx:py-2.5 eggsx:sm:grid-cols-[8rem_1fr]'>
            <dt className='eggsx-quiet eggsx:text-sm'>{name}</dt>
            <dd className='eggsx:min-w-0 eggsx:text-sm eggsx:break-words'>{children}</dd>
        </div>
    );
}
