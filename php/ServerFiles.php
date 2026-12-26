<?php

declare(strict_types=1);

namespace SwitchGame;

use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\DaemonConnection;
use Pterodactyl\Services\Daemon\FilesClient;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/** The files of one server, through its node. */
final class ServerFiles
{
    /** Where games that were left wait, one folder each. */
    public const string OURS = '.games';

    /** Folders in which other extensions keep things of the server. They have pages and rights of their own, so they stay where they are. */
    private const array THEIRS = ['.appsx', '.arktools', '.backups-plus', '.cfxtools', '.factorio', '.files-uploads', '.market', '.network', '.rusttools', '.palworld', '.saves', '.templates', '.terraria', '.trash', '.versions', '.worlds', '.zomboidtools'];

    /** Programs have folders of these names themselves ("config" holds the saved games of many): an extension of such a name keeps nothing by it. */
    private const array PROGRAMS = ['cache', 'config', 'local', 'node', 'steam'];

    /** The list, and by the same rule the folder of every installed extension: ".<its id>". @return list<string> */
    public static function theirs(): array
    {
        $installed = rescue(fn (): array => app(ExtensionRepository::class)->discovered()->keys()->all(), [], false);
        $named = array_map(fn (string $id): string => ".$id", array_values(array_diff(array_map(strval(...), $installed), self::PROGRAMS)));

        return array_values(array_diff(array_unique([...self::THEIRS, ...$named]), [self::OURS]));
    }

    /** What never moves and is never deleted with a game. @return list<string> */
    public static function stay(): array
    {
        return [self::OURS, ...self::theirs()];
    }

    /** What the extension Scanner lays into a server for a moment and takes away itself. */
    public const string PASSING = '/^\.scanner-check-\d+-[0-9a-f]+$/D';

    /** Renames per request. */
    private const int ONCE = 200;

    private readonly FilesClient $files;

    public function __construct(private readonly Server $server)
    {
        $this->files = Daemon::server($server)->files();
    }

    /** @return list<string> the names in a folder; empty when the folder is not there */
    public function in(string $folder): array
    {
        $path = trim($folder, '/');
        // Whether a folder is there, the folder above says: asked for a missing one, the node writes an error into its log.
        if ($path !== '' && ! $this->has($path)) {
            return [];
        }

        return array_map(fn (array $file): string => (string) $file['name'], array_values($this->list($path)));
    }

    /** @return list<array<string, mixed>> the same with all the node says, for a folder that is known to be there */
    public function list(string $folder): array
    {
        return Listing::of($this->server, $folder);
    }

    public function has(string $path): bool
    {
        $above = str_replace('\\', '/', dirname('/'.trim($path, '/')));

        return in_array(basename($path), $this->in($above), true);
    }

    /** @return list<string> what belongs to the game that is there now */
    public function game(): array
    {
        return array_values(array_filter(array_diff($this->in('/'), self::stay()), fn (string $name): bool => preg_match(self::PASSING, $name) !== 1));
    }

    public function folder(string $path): void
    {
        $this->files->createDirectory(basename($path), str_replace('\\', '/', dirname('/'.$path)));
    }

    /**
     * Moves files by renaming them, which takes no time and no space however large they are. What is moved already is left alone, so it can be asked for again.
     *
     * @param  list<string>  $names
     */
    public function move(array $names, string $from, string $to): void
    {
        $at = fn (string $folder, string $name): string => ltrim(trim($folder, '/').'/'.$name, '/');
        foreach (array_chunk($names, self::ONCE) as $some) {
            $this->node()->request('PUT', "/api/servers/{$this->server->uuid}/files/rename", ['timeout' => 45, 'json' => [
                'root' => '/', 'files' => array_map(fn (string $name): array => ['from' => $at($from, $name), 'to' => $at($to, $name)], $some),
            ]]);
        }
    }

    /**
     * Brings the files of a folder of ours back to where the server runs. What lies there under the same name was never moved: a program that was started
     * in between has made it, and it gives way. A folder of another extension never does: one of that name in ours was put there by somebody, and stays.
     *
     * @return bool whether all of it is back
     */
    public function bring(string $folder): bool
    {
        $names = array_values(array_diff($this->in($folder), self::stay()));
        $made = array_values(array_intersect($names, $this->in('/')));
        if ($made !== []) {
            $this->remove(...$made);
        }
        $this->move($names, $folder, '/');

        return array_diff($this->in($folder), self::stay()) === [];
    }

    /** Deletes a folder. A large one takes the node longer than one request may last; the next step looks whether it is gone. */
    public function remove(string ...$paths): void
    {
        foreach (array_chunk($paths, self::ONCE) as $some) {
            $this->node()->request('POST', "/api/servers/{$this->server->uuid}/files/delete", ['timeout' => 45, 'json' => ['root' => '/', 'files' => $some]]);
        }
    }

    /** Takes a folder of ours away when nothing is in it any more, and the one around it too. */
    public function tidy(string $folder): void
    {
        $all = $this->in(self::OURS);
        if (in_array(basename($folder), $all, true) && $this->in($folder) === []) {
            $this->remove($folder);
            $all = array_diff($all, [basename($folder)]);
        }
        if ($all === [] && $this->has(self::OURS)) {
            $this->remove(self::OURS);
        }
    }

    public function text(string $path): string
    {
        return $this->files->getContent($path, 100_000);
    }

    /** Whether somebody has said yes to the licence the game asks for in eula.txt. */
    public function licensed(): bool
    {
        return rescue(fn (): bool => $this->has('eula.txt') && preg_match('/^\s*eula\s*=\s*true\s*$/mi', $this->text('eula.txt')) === 1, false, false);
    }

    private function node(): DaemonConnection
    {
        return DaemonConnection::forNode($this->server->node);
    }
}
