import { useRef, useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { Button, Dialog, Input, NumberInput, Select, Switch, TextArea, cn } from '@pterodactyl/sdk';
import { fieldsOf } from '../api';
import { Picture, scenes } from '../Drawing';
import { Ask, Field, Quiet } from '../parts';
import { listed, useWords } from '../words';
import { admin, type AdminData, type AdminGame, type Draft, type PortNeed } from './api';
import { mark } from '../mark';

interface Props {
    game: AdminGame;
    data: AdminData;
    onClose: () => void;
    onChange: (game: AdminGame) => void;
    onRemoved: (next: AdminData) => void;
}

const LARGEST = { memory: 10_000_000, disk: 100_000_000 };

/** What cannot be saved like this: field => sentence. The same limits as on the panel. */
function mistakes(draft: Draft, t: ReturnType<typeof useWords>['t'], locale: string): Record<string, string> {
    const found: Record<string, string> = {};
    for (const key of ['memory', 'disk'] as const) if (!Number.isInteger(draft[key]) || draft[key] < 0 || draft[key] > LARGEST[key]) found[key] = t('wrong.number', { max: LARGEST[key].toLocaleString(locale) });
    for (const [key, max] of [['name', 60], ['text', 200], ['kind', 40]] as const) if ((draft[key] ?? '').length > max) found[key] = t('values.long', { max });
    draft.ports.forEach((need, place) => {
        const twice = (key: 'variable' | 'offset') => need[key] !== null && draft.ports.some((other, n) => n !== place && other[key] === need[key]);
        if (!need.name.trim()) found[`ports.${place}.name`] = t('wrong.port_name');
        if (twice('variable')) found[`ports.${place}.variable`] = t('wrong.port_variable');
        if (need.offset !== null && (!Number.isInteger(need.offset) || need.offset === 0 || Math.abs(need.offset) > 1000 || twice('offset'))) found[`ports.${place}.offset`] = t('wrong.port_offset');
    });
    return found;
}

export function GameForm({ game, data, onClose, onChange, onRemoved }: Props) {
    const { t, dir, locale, problem } = useWords();
    const { shown, name, text, kind, memory, disk, ports, asked, hidden, only, install } = game;
    const [draft, setDraft] = useState<Draft>({ shown, name, text, kind, memory, disk, ports, asked, hidden, only, install, drawing: game.own_drawing });
    const [asking, setAsking] = useState(false);
    const file = useRef<HTMLInputElement>(null);
    const [touched, setTouched] = useState(false);
    const set = (some: Partial<Draft>) => (setTouched(true), setDraft((all) => ({ ...all, ...some })));
    const save = useMutation({
        mutationFn: () => admin.save(game.id, draft),
        onSuccess: (next) => {
            onChange(next);
            onClose();
        },
    });
    const picture = useMutation({ mutationFn: (chosen: File | null) => (chosen ? admin.picture(game.id, chosen) : admin.noPicture(game.id)), onSuccess: onChange });
    const remove = useMutation({ mutationFn: () => admin.remove(game.id), onSuccess: onRemoved });
    const [pressed, setPressed] = useState(false);
    const missed = mistakes(draft, t, locale);
    // Said when somebody presses Save, and from then on right away. What only the panel can know comes with its answer.
    const wrong = { ...Object.fromEntries(Object.keys(fieldsOf(save.error)).map((field) => [/^(asked|hidden|only)/.exec(field)?.[0] ?? field, missed[field] ?? t('wrong.list')])), ...(pressed ? missed : {}) };
    const press = () => {
        setPressed(true);
        if (Object.keys(missed).length === 0) return save.mutate();
        setTimeout(() => document.querySelector('.eggsx-form .eggsx-field [role="alert"]')?.closest('.eggsx-field')?.scrollIntoView({ block: 'center' }));
    };
    const kinds = [...new Set(data.games.map((one) => one.kind).filter((one) => one !== null))];
    const pictureError = picture.error ? problem(picture.error) : undefined;
    const names = (keys: string[]) => game.variables.filter((one) => keys.includes(one.key)).map((one) => ({ value: one.key, label: `${one.name} (${one.key})` }));
    const all = game.variables.map((one) => one.key);
    const openOnes = game.variables.filter((one) => one.open).map((one) => one.key);

    if (asking)
        return <Ask title={t('admin.remove_ask', { name: game.called })} text={t('admin.remove_text')} yes={t('admin.remove')} busy={remove.isPending} error={remove.error ? problem(remove.error) : null} onYes={() => remove.mutate()} onClose={() => setAsking(false)} />;
    return (
        <Dialog open onClose={save.isPending ? () => undefined : onClose} title={game.called} preventExternalClose={touched}>
            <div ref={mark} dir={dir} className='eggsx-dialog eggsx-form eggsx:flex eggsx:flex-col eggsx:gap-6'>
                <Switch checked={draft.shown} onChange={(on) => set({ shown: on })} label={t('form.shown')} description={game.missing.length ? t('admin.missing', { names: listed(game.missing, locale) }) : t('form.shown_help')} controlPosition='end' />

                <section className='eggsx:flex eggsx:flex-col eggsx:gap-4'>
                    <div className='eggsx:flex eggsx:flex-wrap eggsx:items-center eggsx:gap-4'>
                        <Picture of={{ picture: game.picture, drawing: draft.drawing ?? game.drawing }} className='eggsx:aspect-video eggsx:w-40 eggsx:shrink-0 eggsx:rounded-lg' />
                        <div className='eggsx:min-w-0 eggsx:flex-1 eggsx:basis-48'>
                            <input
                                ref={file}
                                type='file'
                                accept='image/png,image/jpeg,image/webp'
                                className='eggsx:sr-only'
                                tabIndex={-1}
                                aria-hidden
                                onChange={(event) => {
                                    const chosen = event.target.files?.[0];
                                    if (chosen) picture.mutate(chosen);
                                    event.target.value = '';
                                }}
                            />
                            <div className='eggsx:flex eggsx:flex-wrap eggsx:gap-2'>
                                <Button className='eggsx:min-h-10' isSecondary isLoading={picture.isPending} onClick={() => file.current?.click()}>
                                    {t('form.picture')}
                                </Button>
                                {game.picture && (
                                    <Button className='eggsx:min-h-10' isSecondary color='grey' disabled={picture.isPending} onClick={() => picture.mutate(null)}>
                                        {t('form.no_picture')}
                                    </Button>
                                )}
                            </div>
                            <p className={cn('eggsx:mt-1.5 eggsx:text-sm', pictureError ? 'eggsx-error' : 'eggsx-quiet')} role={pictureError ? 'alert' : undefined}>
                                {pictureError ?? t('form.picture_help')}
                            </p>
                        </div>
                    </div>
                    {!game.picture && (
                        <div role='radiogroup' aria-label={t('form.drawing')} className='eggsx-drawings'>
                            {Object.keys(scenes).map((one) => (
                                <label key={one} className='eggsx-choice eggsx:cursor-pointer eggsx:overflow-hidden eggsx:rounded-md eggsx:border'>
                                    <input type='radio' className='eggsx:sr-only' name='eggsx-drawing' aria-label={t(`drawings.${one}`)} checked={(draft.drawing ?? game.drawing) === one} onChange={() => set({ drawing: one })} />
                                    <Picture of={{ picture: null, drawing: one }} className='eggsx:aspect-video eggsx:w-full' />
                                </label>
                            ))}
                        </div>
                    )}
                </section>

                <section className='eggsx:flex eggsx:flex-col eggsx:gap-4'>
                    <Field label={t('form.name')} error={wrong['name']}>
                        {(id, said) => <Input id={id} aria-describedby={said} className='eggsx:min-h-10' dir='auto' maxLength={60} placeholder={game.egg.name} value={draft.name ?? ''} onChange={(event) => set({ name: event.target.value })} />}
                    </Field>
                    <Field label={t('form.text')} help={t('form.text_help')} error={wrong['text']}>
                        {(id, said) => <TextArea id={id} aria-describedby={said} rows={2} dir='auto' maxLength={200} value={draft.text ?? ''} onChange={(event) => set({ text: event.target.value })} />}
                    </Field>
                    <Field label={t('form.kind')} help={t('form.kind_help')} error={wrong['kind']}>
                        {(id, said) => (
                            <>
                                <Input id={id} aria-describedby={said} className='eggsx:min-h-10' dir='auto' maxLength={40} list={`${id}-list`} value={draft.kind ?? ''} onChange={(event) => set({ kind: event.target.value })} />
                                <datalist id={`${id}-list`}>
                                    {kinds.map((one) => (
                                        <option key={one} value={one} />
                                    ))}
                                </datalist>
                            </>
                        )}
                    </Field>
                </section>

                <section className='eggsx:grid eggsx:gap-4 eggsx:sm:grid-cols-2'>
                    {(['memory', 'disk'] as const).map((key) => (
                        <Field key={key} label={t(`form.${key}`)} help={t('form.zero')} error={wrong[key]}>
                            {(id, said) => <NumberInput id={id} aria-describedby={said} className='eggsx:min-h-10' value={draft[key]} format={{ useGrouping: false }} onValueChange={(value) => set({ [key]: value ?? 0 })} />}
                        </Field>
                    ))}
                </section>

                <PortNeeds all={draft.ports} variables={names(all)} wrong={wrong} onChange={(next) => set({ ports: next })} />

                <section className='eggsx:flex eggsx:flex-col eggsx:gap-4'>
                    {game.variables.length > 0 && (
                        <>
                            <Field label={t('form.asked')} help={t('form.asked_help')} error={wrong['asked']}>
                                {(id, said) => <Select id={id} multiple aria-describedby={said} value={draft.asked} options={names(openOnes.filter((key) => !draft.hidden.includes(key)))} onChange={(next) => set({ asked: next.map(String) })} />}
                            </Field>
                            <Field label={t('form.hidden')} help={t('form.hidden_help')} error={wrong['hidden']}>
                                {(id, said) => <Select id={id} multiple aria-describedby={said} value={draft.hidden} options={names(openOnes)} onChange={(next) => set({ hidden: next.map(String), asked: draft.asked.filter((key) => !next.includes(key)) })} />}
                            </Field>
                        </>
                    )}
                    <Field label={t('form.install')} help={t('form.install_help')}>
                        {(id, said) => <Select id={id} aria-describedby={said} value={draft.install} options={(['always', 'never', 'person'] as const).map((value) => ({ value, label: t(`form.install_${value}`) }))} onChange={(next) => set({ install: next as Draft['install'] })} />}
                    </Field>
                    <Field label={t('form.only')} help={t('form.only_help')} error={wrong['only']}>
                        {(id, said) => <Select id={id} multiple aria-describedby={said} value={draft.only} options={data.eggs.filter((egg) => egg.id !== game.egg.id).map((egg) => ({ value: egg.id, label: egg.name }))} onChange={(next) => set({ only: next.map(Number) })} />}
                    </Field>
                </section>

                <div>
                    <Button className='eggsx:min-h-10' isSecondary color='red' onClick={() => setAsking(true)}>
                        {t('admin.remove')}
                    </Button>
                    <Quiet className='eggsx:mt-1.5'>{t('admin.remove_text')}</Quiet>
                </div>
                {(save.error || (pressed && Object.keys(missed).length > 0)) && (
                    <p role='alert' className='eggsx-error eggsx:text-sm'>
                        {Object.keys(wrong).length ? t('values.wrong') : problem(save.error)}
                    </p>
                )}
            </div>
            <Dialog.Footer>
                <Button className='eggsx:min-h-10' isSecondary color='grey' disabled={save.isPending} onClick={onClose}>
                    {t('close')}
                </Button>
                <Button className='eggsx-save eggsx:min-h-10' isLoading={save.isPending} onClick={press}>
                    {t('form.save')}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
}

/** The ports a game needs besides the main one: what each is for, the variable that is told its number, and its place if it must have one. */
function PortNeeds({ all, variables, wrong, onChange }: { all: PortNeed[]; variables: { value: string; label: string }[]; wrong: Record<string, string>; onChange: (all: PortNeed[]) => void }) {
    const { t } = useWords();
    const put = (place: number, some: Partial<PortNeed>) => onChange(all.map((one, n) => (n === place ? { ...one, ...some } : one)));
    return (
        <section className='eggsx-port-needs'>
            <p className='eggsx:text-sm eggsx:font-medium'>{t('form.ports')}</p>
            <Quiet className='eggsx:mt-0.5'>{t('form.ports_help')}</Quiet>
            <ul className='eggsx:mt-3 eggsx:flex eggsx:flex-col eggsx:gap-3'>
                {all.map((need, place) => (
                    <li key={place} className='eggsx-port-need eggsx:grid eggsx:gap-3 eggsx:rounded-lg eggsx:border eggsx:border-border eggsx:p-3 eggsx:sm:grid-cols-2'>
                        <Field label={t('form.port_name')} error={wrong[`ports.${place}.name`]}>
                            {(id, said) => <Input id={id} aria-describedby={said} className='eggsx:min-h-10' dir='auto' maxLength={40} value={need.name} onChange={(event) => put(place, { name: event.target.value })} />}
                        </Field>
                        <Field label={t('form.port_variable')} error={wrong[`ports.${place}.variable`]}>
                            {(id, said) => <Select id={id} aria-describedby={said} value={need.variable ?? ''} options={[{ value: '', label: t('form.port_no_variable') }, ...variables]} onChange={(value) => put(place, { variable: String(value) || null })} />}
                        </Field>
                        <Field label={t('form.port_offset')} help={t('form.port_offset_help')} error={wrong[`ports.${place}.offset`]}>
                            {(id, said) => <NumberInput id={id} aria-describedby={said} className='eggsx:min-h-10' value={need.offset} format={{ useGrouping: false }} onValueChange={(value) => put(place, { offset: value })} />}
                        </Field>
                        <div className='eggsx:flex eggsx:items-end eggsx:justify-end'>
                            <Button className='eggsx:min-h-10' isSecondary color='grey' onClick={() => onChange(all.filter((_, n) => n !== place))}>
                                {t('form.port_remove')}
                            </Button>
                        </div>
                    </li>
                ))}
            </ul>
            {all.length < 20 && (
                <Button className='eggsx:mt-3 eggsx:min-h-10' isSecondary onClick={() => onChange([...all, { name: '', variable: null, offset: null }])}>
                    {t('form.port_add')}
                </Button>
            )}
        </section>
    );
}
