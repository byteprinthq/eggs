import { http } from '@pterodactyl/sdk';
import type { Change, Look } from '../api';

export interface PortNeed {
    name: string;
    variable: string | null;
    offset: number | null;
}

export interface AdminGame extends Look {
    id: number;
    egg: { id: number; name: string };
    called: string;
    shown: boolean;
    name: string | null;
    text: string | null;
    kind: string | null;
    own_drawing: string | null;
    memory: number;
    disk: number;
    ports: PortNeed[];
    asked: string[];
    hidden: string[];
    only: number[];
    install: 'always' | 'never' | 'person';
    /** Values without which it cannot start and nobody is asked for. */
    missing: string[];
    servers: number;
    variables: { key: string; name: string; open: boolean }[];
}

export interface AdminData {
    games: AdminGame[];
    eggs: { id: number; name: string; offered: boolean }[];
}

export interface AdminChange extends Change {
    server: { id: number; name: string };
    stuck: boolean;
}

export interface AdminKept {
    id: number;
    name: string;
    folder: string;
    size: number | null;
    at: string | null;
    server: { id: number; name: string };
    node: string;
}

export type Draft = Pick<AdminGame, 'shown' | 'name' | 'text' | 'kind' | 'memory' | 'disk' | 'ports' | 'asked' | 'hidden' | 'only' | 'install'> & { drawing: string | null };

const base = '/api/admin/extensions/eggs';
export const admin = {
    games: async () => (await http.get<AdminData>(`${base}/games`)).data,
    add: async (eggs: number[]) => (await http.post<AdminData>(`${base}/games`, { eggs })).data,
    save: async (id: number, draft: Draft) => (await http.put<AdminGame>(`${base}/games/${id}`, draft)).data,
    remove: async (id: number) => (await http.delete<AdminData>(`${base}/games/${id}`)).data,
    picture: async (id: number, file: File) => {
        const form = new FormData();
        form.append('picture', file);
        return (await http.post<AdminGame>(`${base}/games/${id}/picture`, form, { headers: { 'Content-Type': 'multipart/form-data' } })).data;
    },
    noPicture: async (id: number) => (await http.delete<AdminGame>(`${base}/games/${id}/picture`)).data,
    changes: async () => (await http.get<{ changes: AdminChange[] }>(`${base}/changes`)).data.changes,
    kept: async () => (await http.get<{ kept: AdminKept[] }>(`${base}/kept`)).data.kept,
    release: async (id: number) => (await http.post(`${base}/changes/${id}/release`)).data,
};

export const GAMES = ['eggsx', 'admin', 'games'];
