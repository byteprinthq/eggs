import './styles.css';
import { useOpen } from './plans';
import { definePterodactylExtension } from '@pterodactyl/sdk';
import { ServerGames } from './admin/ServerGames';

export default definePterodactylExtension({
    setup({ screens, forms, views }) {
        screens.register('main', () => import('./Page'), { visible: ({ server }) => useOpen('eggs', server) });
        screens.register('admin', () => import('./admin/Main'));
        forms.extend('admin.server', ServerGames);
        // While a game is installed the panel shuts the server. Then this shows how far it is, instead of a notice without an end.
        views.override('server.conflict', { load: () => import('./Conflict') });
    },
});
