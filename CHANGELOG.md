# Changelog

## 1.1.2

- A change of game is no longer answered with an error when another extension cannot be asked whether it is at work
- A change of game leaves the folder .files-uploads where it is, where Files keeps uploads that are not finished
- A change of game also waits while Market still reads or waits and while a job of Backups Plus waits, and when the question whether another extension is at work cannot be answered
- Lighter: the looks of its dialogs no longer make the browser work through the whole page after every small change
- Quieter in the background: nothing runs on the schedule of the panel while no change of game waits to be picked up again

## 1.1.1

- On a panel with Factorio installed every change of game was answered with an error; it works again

## 1.1.0

- A waiting time between two changes of a server, set by the owner of the panel
- For each game: the install script of the egg always runs, never runs, or the person who changes the game decides. Games that are there keep running it
- Groups can be kept apart: a server then only changes to games of the group of its own game
- Switch Game leaves the folder .factorio where it is, and waits while Factorio is at work on a server
- An archive of the whole server works when Trash is installed too; it was refused before

## 1.0.4

- A change of game waits while Templates or Saves are at work on the server
- A change of game that can no longer be read is left out of the pages, which answered with an error before

## 1.0.3

- Each tab has its own address: the browser's back button goes one tab back, and a reload stays where one was.
- Changes to a game are no longer lost by the Escape key or a press beside the window.
- The folders of Terraria, Palworld and Templates are left alone too.
- Every page of the panel starts faster: the addresses of Switch Game are only read when somebody asks for them

## 1.0.2

- Refusals about the closed folder and about a server whose game is changing are in the language of the person

## 1.0.1

- Somebody who opens the page right after starting the server is told that it runs, and needs the right to stop it. Before, the panel's memory of up to 20 seconds counted
- The notice that the licence has to be accepted goes by itself once it was accepted or the server runs
- Work in the background no longer lets the memory of the panel's queue grow from hour to hour
- Folders with 50,000 files need half the memory
- A server that is suspended at the very moment its installation begins stays suspended

## 1.0.0

- An installer that broke off and left nothing is named as such, and the old game is never deleted then
- A change of game never moves or deletes a folder of another extension, also of ones added later; tests/run.sh runs every test
- A refused change says how many are allowed and when the next one works
- Works with Plans: changes per day and kept games per group of eggs
First version.

- Another game on the same server, with a summary before, steps while it happens, and everything back if one fails
- Old games are kept in a folder of their own, deleted after a backup, or deleted right away
- Going back without an installation
- Ports a game needs come from the free ones and are given back; a page to note, ask for and give back ports
- Offers of the owner: names, sentences, groups, pictures or ten drawings, smallest sizes, ports, asked and hidden variables, per server or per egg
- A kept game is compared with a list on the panel before it comes back; what is missing, new or changed is shown and asked for
- While a game changes, the panel refuses whatever could get in the way, and every step looks again
- Folders of other extensions stay where they are
- The owner sees running changes and every kept game with its place; removing leaves nothing on the panel and the kept games on the servers
