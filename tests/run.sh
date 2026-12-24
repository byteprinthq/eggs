#!/usr/bin/env bash
# run.sh <panel> [part ...]: every test of Switch Game on a test panel with the extension installed (byteprint-all, byteprint-live1 ...).
# Makes its own games, people and server and takes away only those. Parts: units ask folders plans big home stray round fail odd hard.
# All of them take longer than one turn of 20 minutes: give the parts in two or three calls then. Never point it at a panel people use.
set -u; cd "$(dirname "$0")"; export MSYS_NO_PATHCONV=1
panel=${1:?which panel, e.g. byteprint-all}; shift; box=$panel-panel-1
# hard is last: it lets go of a server by force while the node still installs there, so the next installation would be refused.
parts=${*:-units ask folders plans big home stray round fail odd hard}
run=eggsrun$(printf '%06x' $((RANDOM * 32768 + RANDOM & 0xffffff))); dir=/tmp/$run-tests
say() { echo "$*"; }
inside() { local most=$1; shift; docker exec -w "$dir/tests" "$box" timeout "$most" php "$@" 2>&1; }
docker exec "$box" php -v >/dev/null 2>&1 || { say "setup: the panel $box does not answer"; exit 1; }
docker exec "$box" mkdir -p "$dir" && tar -C .. --exclude=./node_modules --exclude=./.git --exclude=./art --exclude=./src --exclude=./dist --exclude=./.dev -cf - . | docker exec -i "$box" tar -C "$dir" -xf - || { say "setup: the files could not be copied"; exit 1; }
tidy() {
    out=$(inside 600 fixtures.php remove "$run") || { say "tidy: WRONG, not everything of $run was taken away: $(echo "$out" | tail -n 3)"; bad=1; }
    docker exec "$box" rm -rf "$dir"
}
bad=0
trap 'tidy; exit 143' INT TERM HUP
out=$(inside 600 fixtures.php make "$run") || { say "setup: did not run: $(echo "$out" | grep -v '^ *$' | tail -n 4)"; bad=1; tidy; exit 1; }
for part in $parts; do
    case $part in
        units) out=$(inside 600 units.php "$run") ;;
        ask) out=$(inside 600 ask.php "$run" "Harbour Race") ;;
        folders | plans) out=$(inside 600 "$part.php" "$run") ;;
        big) out=$(inside 600 big.php) ;;
        home | stray | round | fail | hard | odd) out=$(inside 1100 live.php "$run" "$part") ;;
        *) say "$part: there is no such part"; bad=1; continue ;;
    esac
    code=$?
    # The last line that counts: "N asked, all as wanted", "N checked, all as wanted", "N asked, 0 wrong" or "M of N wrong".
    end=$(echo "$out" | grep -E '^[0-9]+ (asked|checked), (all as wanted|[0-9]+ wrong)$|^[0-9]+ of [0-9]+ wrong$' | tail -n 1)
    if [ "$code" = 0 ] && echo "$end" | grep -qE 'all as wanted| 0 wrong'; then
        # "home" only puts the server back to its own game: with nothing to put back it has nothing to look at.
        if [ "$part" = home ] && echo "$end" | grep -q '^0 '; then say "home: nothing to put back"; else say "$part: $(echo "$end" | grep -oE '^[0-9]+') right"; fi
    elif [ -n "$end" ]; then
        say "$part: WRONG, $end"; echo "$out" | grep '^WRONG' | head -n 8; bad=1
    else
        say "$part: did not run to the end (code $code)"; echo "$out" | grep "^WRONG" | head -n 8; echo "$out" | grep -v "^ *$" | tail -n 8; bad=1
    fi
    echo "$out" | grep -E 'was not tried' | sed "s/^/$part: skipped, /"
done
tidy
exit $bad
