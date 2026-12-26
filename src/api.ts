import { http } from '@pterodactyl/sdk';

export type StepName = 'check' | 'stop' | 'backup' | 'away' | 'change' | 'install' | 'bring' | 'settle' | 'start';
export type Files = 'keep' | 'backup' | 'empty';

export interface Look {
    drawing: string;
    picture: string | null;
}

export interface Change {
    id: number;
    kind: 'switch' | 'back';
    files: Files;
    status: 'running' | 'done' | 'failed' | 'cancelled';
    undoing: boolean;
    step: StepName;
    steps: StepName[];
    from: string;
    to: string;
    note: string | null;
    by: string;
    at: string;
    finished: string | null;
    backup: string | null;
    can_cancel: boolean;
    cancelling: boolean;
    waiting: 'node' | 'installer' | null;
}

export interface Game extends Look {
    id: number;
    name: string;
    text: string | null;
    kind: string | null;
    memory: number;
    disk: number;
    ports: number;
    fits: { memory: boolean; disk: boolean; ports: boolean };
    same: boolean;
    /** Waits among the games of this server already. */
    kept: number | null;
}

export interface Kept extends Look {
    id: number;
    name: string;
    size: number | null;
    at: string | null;
    leaving: boolean;
    back: boolean;
}

export interface PageData {
    barred: 'closed' | 'subusers' | null;
    can_switch: boolean;
    can_delete: boolean;
    can_ports: boolean;
    now: Look & { name: string };
    server: { memory: number; disk: number };
    games: Game[];
    kept: Kept[];
    keep: number;
    left_today: number | null;
    /** Changes a day this server may have. 0: no limit. */
    per_day: number;
    /** When the next change is possible, once the number of a day is used up. */
    again: string | null;
    versions: boolean;
    running: Change | null;
    history: Change[];
}

/** Null: the node has not counted yet, and it is too much to add up here. */
export interface Room {
    limit: number;
    used: number | null;
    kept: number | null;
    now: number | null;
}

/** What is different in the folder of a kept game since it was put there. */
export interface Found {
    mark: string;
    missing: string[];
    added: string[];
    changed: string[];
    more: number;
}

export interface Variable {
    key: string;
    name: string;
    about: string;
    value: string;
    secret: boolean;
    set: boolean;
    asked: boolean;
    required: boolean;
    kind: 'switch' | 'choice' | 'number' | 'text';
    options: string[];
    min: number | null;
    max: number | null;
}

export interface Plan {
    from: string;
    to: Look & { name: string };
    running: boolean;
    can_start: boolean;
    disk: Room & { needs: number };
    files: Record<Files, string | null>;
    keep: number;
    ports: { use: { port: number; name: string; new: boolean }[]; back: number[] };
    schedules: number;
    /** Folders of other extensions that stay. */
    stays: string[];
    found: Found | null;
    replaced: ('image' | 'startup')[];
    images: string[];
    variables: Variable[];
    same: boolean;
    memory: number;
    /** until when the server waits after its last change */
    wait: string | null;
    /** only on a change to a new game */
    install?: 'always' | 'never' | 'person';
    stops: string[];
    per_day: number;
    again: string | null;
    rights: string[];
}

export type Target = { game: number } | { kept: number };

export interface Wish {
    files: Files;
    sure: boolean;
    start: boolean;
    /** only where the owner leaves the install script to the person */
    install?: boolean;
    trust?: string;
    image?: string;
    variables?: Record<string, string>;
}

export interface Port {
    id: number;
    address: string;
    port: number;
    notes: string | null;
    main: boolean;
    needed: boolean;
}

export interface PortsData {
    ports: Port[];
    limit: number;
    left: number;
    free: boolean;
    range: string | null;
    asks: boolean;
    can_ask: boolean;
    can_note: boolean;
    can_give: boolean;
}

const at = (server: string, path = '') => `/api/client/servers/${server}/extensions/eggs${path}`;
const own = (path: string) => `/api/client/extensions/eggs${path}`;
const slow = { timeout: 60_000 };

export const api = {
    page: async (server: string) => (await http.get<PageData>(at(server))).data,
    room: async (server: string) => (await http.get<Room>(at(server, '/room'), slow)).data,
    plan: async (server: string, target: Target) => (await http.post<Plan>(at(server, '/plan'), target, slow)).data,
    start: async (server: string, target: Target, wish: Wish) => (await http.post<{ running: Change }>(at(server, '/changes'), { ...target, ...wish }, slow)).data,
    /** These two answer while a server installs, too. */
    running: async (server: string) => (await http.get<{ running: Change | null; can_switch: boolean }>(own(`/running/${server}`))).data,
    cancel: async (server: string) => (await http.post(own(`/running/${server}/cancel`))).data,
    remove: async (server: string, kept: number) => (await http.delete(at(server, `/kept/${kept}`))).data,
    ports: async (server: string) => (await http.get<PortsData>(at(server, '/ports'))).data,
    look: async (server: string, port: number) => (await http.get<{ free: boolean; near: number[] }>(at(server, '/ports/look'), { params: { port } })).data,
    ask: async (server: string, port: number | null) => (await http.post<{ port: number }>(at(server, '/ports'), { port })).data,
    note: async (server: string, port: number, notes: string) => (await http.put(at(server, `/ports/${port}`), { notes })).data,
    give: async (server: string, port: number) => (await http.delete(at(server, `/ports/${port}`))).data,
};

/** The word our own answers carry when something cannot be done; the languages have a sentence for each. */
export function stopOf(error: unknown): string | null {
    const stop = (error as { response?: { data?: { stop?: unknown } } } | null)?.response?.data?.stop;
    return typeof stop === 'string' ? stop : null;
}

/** The rule each refused field broke, "variables.MAX_PLAYERS" => "required". The panel's own sentences are English and name fields as programs do. */
export function fieldsOf(error: unknown): Record<string, string> {
    const data = (error as { response?: { status?: number; data?: { errors?: unknown } } } | null)?.response;
    if (data?.status !== 422 || !data.data?.errors) return {};
    const errors = data.data.errors;
    if (Array.isArray(errors)) return Object.fromEntries(errors.map((one: { meta?: { source_field?: string; rule?: string } }) => [one.meta?.source_field ?? '', one.meta?.rule ?? 'refused']));
    return Object.fromEntries(Object.entries(errors as Record<string, string[]>).map(([name]) => [name, 'refused']));
}
