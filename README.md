# Switch Game

Use the same server for another game, and come back to the one before.

Made by [Zrzur](https://zrzur.com), part of [Byteprint](https://github.com/byteprinthq): extensions and a new look for Pterodactyl v2.

![The page Switch Game of a server with a card for each game](art/page.webp)

## What you get

A page "Switch Game" on every server:

- **The games you offer**, as calm cards with a picture of yours or one of ten plain drawings, one sentence, and what the game needs. Every card says whether
  this server has enough memory, disk space and ports for it. With more than a few games there are a search and groups.
- **A summary before anything happens**: what becomes of the files, whether a kept game is still whole, which ports come and go, what the disk holds, and a short form with only the values that matter.
- **Three ways for the old files.** Keep them, and they wait in a folder of their own. Delete them after a backup. Or delete them right away.
- **The change itself, step by step**: stop, put the files away, change the game, install, start. Files are moved by renaming, so that takes no time and no
  space. You can close the page, it goes on by itself.
- **Everything goes back if a step fails**: files, start command, image, values and ports. Until the new game is in place nothing is deleted.
- **Your games**: what waits on this server, with size and date. Going back needs no installation. The bar shows how much of the disk they use.
- **Ports**: a game gets the extra ports it needs from the free ones of the node, and they are given back afterwards. People can note what a port is for, ask
  for one more, wish for a number and give one back.
- **The install script, per game**: it always runs, never runs, or the person decides. Without it the server folder stays empty unless the game fetches
  its files itself at start.
- **Groups kept apart**, if you want: a server then only changes to games of the group of the game it has or came with. A game can also be limited to
  servers coming from certain eggs, and switching can be off for one server (on that server in the admin area).
- **A waiting time** between two changes, if you set one.
- **A history** of what was changed, when and by whom. It is in the activity log of the server too.

If the extension [Versions](https://github.com/byteprinthq/versions) is installed and somebody chooses another edition of the same game, the page points
there: Versions changes only the software and keeps the worlds.

## Every feature in pictures

### See which games fit

Every card says whether the server has enough memory, disk space and ports for the game.

![Seven games, one of which needs more memory than the server has](art/games.webp)

### Read before anything happens

Choose what becomes of the old files, and see which ports are added.

![The summary before switching to Valheim](art/summary.webp)

### Watch the change

Step by step. You can close the page, it goes on by itself.

![The steps while the new game is installed](art/progress.webp)

### Come back to a game

Games you kept wait under Your games. Going back needs no installation.

![A kept game with the buttons to delete it or go back, and the history](art/yours.webp)

### Look after the ports

See the ports of the server, note what each is for and ask for one more.

![The ports of the server](art/ports.webp)

### Choose the games on offer

Pick the eggs people may switch to and what each game needs.

![The list of games on offer in the administration](art/admin.webp)

### Set up a game

A picture, one sentence, a group, the least memory and disk, and the ports the game needs.

![The form for one game](art/form.webp)

### See every change

All changes over all servers.

![The changes over all servers](art/changes.webp)

### Rules for a change

For each game whether its install script runs, and in the settings a waiting time between two changes and groups that are kept apart.

![The dialog of a change with the choice about the install script](art/change.webp)

![The dialog that says when the next change works](art/wait.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The page Switch Game in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The page on a phone">

## With Plans

With the extension Plans you decide per group of eggs whether Switch Game is there at all, how often a server may change its game in a day and how many games it
may keep (of the plan and the settings here, the lower number counts). Which game may come from which egg is still set on each game, under "Only for servers that
come from": both apply. While it is closed for a server, its kept games stay where they are and a change that is running is finished. Without Plans nothing changes.

## Install

    byp install https://github.com/byteprinthq/eggs

You need Pterodactyl v2 and [byp](https://github.com/byteprinthq/byteprint). Without byp: take the `.byp` file from the newest release, rename it to
`.pteroext` and upload it under Admin, Extensions. The queue worker and the scheduler of the panel have to run, as the panel itself needs them.

**Nobody can switch until you offer games.** Open Admin, Switch Game, add some eggs and show them.

## Offer games

Admin, Switch Game. Every egg of your panel can be a game. For each you decide:

| | |
| --- | --- |
| On offer | People see it. New ones start hidden |
| Name, sentence, group, picture | A picture is drawn again as 640 by 360; nothing else of the file is kept |
| Memory and disk at least | A server with less cannot switch to it |
| More ports | What each is for, the variable that gets its number, and its distance from the main port if the game expects one |
| Ask people for | The variables in the short form. Values without a default are always asked for |
| Never show | Variables people are not told about here |
| Only for servers that come from | Certain eggs. The one a server came with counts, and the one it has now |

If an egg has a variable without a value that nobody can fill in, the list says so, and nobody can switch to it until you fix it.

On the page of a server (Admin, Servers) you can forbid changes for this server, or choose the games it may use.

## Settings

Admin, Extensions, Switch Game:

| Setting | At the start | |
| --- | --- | --- |
| Changes per day | 5 | For one server, within 24 hours. One that failed counts too, once files had moved. 0: as often as people like |
| Waiting time after a change | 0 | Minutes a server waits after a change before the next one, at most a week |
| Keep the groups apart | off | On: a server only changes to games of its own group |
| Kept games per server | 3 | They count towards the disk. 0: old files are always deleted |
| Subusers can change the game | on | If they have the right. Off: only the owner of the server and administrators |
| Longest time to install | 60 minutes | After this the change is given up |
| People can get and give back ports here | on | |
| Ports people may have | empty | For example `25565-25600, 27015`. Empty: every free one |
| A game may go above the port limit | off | On: a server gets the ports you listed for a game even if its own limit is lower |

## Rights

| Right | |
| --- | --- |
| `ext.eggs.view` | See the page |
| `ext.eggs.switch` | Change the game and go back |
| `ext.eggs.delete` | Delete kept games |

A change also needs the panel's own rights for what it touches: change files and startup, reinstall; stop when the server runs; add or remove ports when some come
or go; delete files and create backups for those ways. The summary names what is missing. Ports need the panel's rights for the network.

Going back uses the image and the start line the game had if you gave them to the server or your egg still offers them. Otherwise it gets those of the egg as it is now, and
the summary says so. Before files are deleted at the end of a change, the rights are looked at once more; without them the old game is kept instead.

## What leaves your panel

Nothing. The node fetches what the install script of an egg fetches, as with every installation.

## Good to know

- Memory, disk and processor of a server never change. Only free ports on the address of the server are used, never one of somebody else.
- Kept games are in the folder `.games` of the server, each in one with a name made up by chance. The file manager does not show it and does not let anybody in.
  **It is not a safe, though.** Whoever may use SFTP on the server, or may upload files, can still read or write there: the panel hands out an address for uploads
  that is good for the whole server for 15 minutes, and Wings does not ask the panel which folder somebody then names. The game itself can reach it as well.
- That is why nothing in there is trusted. When a game is put away, the panel writes down its files with size and time. Before it comes back, before anything is
  stopped or moved, that list is compared with what is there. Is the folder gone, it says so and nothing happens. Are files missing, new or changed, the summary
  names them, and somebody has to say yes to exactly these. Of a very large game (more than 400 folders or 20,000 files) the list holds only the upper part, and
  a file with the same size and the same time counts as the same.
- Folders of our other extensions (`.trash`, `.backups-plus`, `.network`, `.rusttools`, `.worlds`, `.market`, `.versions`) stay where they are, with everything in
  them that belongs to the old game. The summary names them. Do not use "undo" of Versions or Market for the old game while the new one is there.
- **While a game is being changed, the panel refuses everything that could get in the way**: start, stop, commands, backups and restoring them, files, upload addresses,
  schedules, reinstalling, transfers, startup values, ports and other extensions. A schedule whose time comes runs right after. Before every step it is looked at
  again whether something else is at work. What the panel cannot refuse: the start and stop buttons of the console, which talk to the node directly, and SFTP. If
  somebody starts the server that way, it is stopped again.
- A size the node has not counted yet is added up by the extension. If that is too much, it says that it does not know, and where the disk has a limit it waits
  until it is known.
- Restoring a backup with "delete all files" deletes kept games too.
- A backup made while games wait contains them too, unless the server ignores `.games`.
- **An installer cannot be stopped from outside**; Wings has no way for it. If one takes too long or somebody cancels, the files come back once it has ended. If it never
  ends, Admin, Switch Game, Changes says what to do.
- While a game is installed, the panel closes the pages of a server. Switch Game shows its steps there.
- An egg that forbids changing certain files (its file denylist) can keep them from being put away. Then the change ends and everything stays as it was.
- A game never accepts a licence for anybody. If it has to be accepted first, the page says so and the console asks.
- The panel's own activity page shows its sentences only in English. For any other language it needs the extension [Languages](https://github.com/byteprinthq/languages); the pages of this extension do not.

## Switch it off while games are being changed

Admin, Switch Game, Changes shows on top what is running. If you switch the extension off then, those changes stop where they are: the server stays off, and the files of the
old game wait in their folder. **Nothing is lost.** Switch it on again, and within a few minutes they go on by themselves. Do not reinstall or start such a server
in between.

## Remove it

    byp remove eggs

This is refused while a game is being changed, because only this extension knows how to bring its files back. If you switched the extension off in the middle of a change,
switch it on, wait until it is done, and then remove it.

Remove it while it is switched on. Then everything of it on the panel goes: tables, offers, history, settings and rights. If it was off, its
clean-up cannot run: its three tables stay, and `byp` names them and says how to catch up. Servers go on with the game they have, and keep the ports they got for it.

**Kept games stay on the servers.** They belong to the people who use them. Admin, Switch Game, Kept games shows before you remove it which server on which node has which game,
with folder and size. Afterwards the folder `.games` shows up in the file manager, and people can move the files back or delete them. If you install Switch Game again
later, it does not know these folders any more and leaves them alone.

## Build it yourself

    byp dev

`tests/units.php`, `tests/ask.php` and `tests/live.php` (real changes, so only on a server for tests) run inside a panel; the first lines say how.

## Made by Zrzur

This is part of [Byteprint](https://github.com/byteprinthq), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.
