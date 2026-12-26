#!/bin/bash
# Linux: inside a container of one release on one CPU, runs the suite on every PHP of each series
# given, in one job:
#
#   docker run --rm --platform linux/arm64 -v "$PWD:/src:ro" -v "$TEMP/cells:/cells" \
#       debian:trixie bash /src/.github/scripts/linux-cells.sh "8.4 8.5 8.6"
#
# Topside is PHP, so nothing is compiled here. Each PHP is the one a user of that release installs:
#   thread-safe  php<series>-zts from the php-io-extensions apt repository
#   system       php<series> from the release itself, or from packages.sury.org where the release
#                does not carry that series; a series neither has for this release and CPU is
#                not run, and the summary says so
# Once packages.sury.org is added, apt takes the newer of its PHP and the release's own.
#
# The extensions the suite needs are the ext-* entries under require-dev in composer.json, each
# installed from the apt repository as a user gets it, and loaded from the .ini its package
# installs. A thread-safe PHP also gets ext-parallel, which a manifest cannot require of every PHP:
# the painting thread route runs on it, and a thread-safe cell that cannot run a thread fails
# here, where it would otherwise skip that route's tests and pass.
#
# Composer resolves the dependencies afresh for each PHP series, as it does for a user on that
# PHP, and it is Composer that refuses a PHP below the floor composer.json sets.
set -euo pipefail

SERIES_LIST="${1:?usage: linux-cells.sh \"<major.minor> ...\"}"

SOURCE=/src
SUMMARY=/cells/summary.md
SUITE=/work/suite
REPOSITORY=https://php-io-extensions.github.io/apt
# A run of the suite that has not ended in this many seconds is hung. 32-bit ARM may run under an
# emulator, several times slower than the CPU itself.
SUITE_LIMIT=600
export DEBIAN_FRONTEND=noninteractive COMPOSER_ALLOW_SUPERUSER=1

mkdir -p /cells "$SUITE"
: > "$SUMMARY"

started=$SECONDS
apt-get update -qq
apt-get install -y -qq --no-install-recommends ca-certificates curl composer unzip > /dev/null
. /etc/os-release

install -d /etc/apt/keyrings
curl -fsSL --retry 4 "$REPOSITORY/key.gpg" -o /etc/apt/keyrings/php-io-extensions.gpg
echo "deb [signed-by=/etc/apt/keyrings/php-io-extensions.gpg] $REPOSITORY $VERSION_CODENAME main" \
    > /etc/apt/sources.list.d/php-io-extensions.list

# A series the release does not carry comes from packages.sury.org, where its users get it.
for series in $SERIES_LIST; do
    if [[ -z "$(apt-cache search --names-only "^php${series}-cli\$")" ]] \
        && curl -fsSIo /dev/null "https://packages.sury.org/php/dists/${VERSION_CODENAME}/Release"; then
        curl -fsSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb
        dpkg -i /tmp/debsuryorg-archive-keyring.deb > /dev/null
        echo "deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ ${VERSION_CODENAME} main" \
            > /etc/apt/sources.list.d/sury-php.list
        break
    fi
done
apt-get update -qq

# The suite runs from a copy, so the checkout stays as it was.
tar -C "$SOURCE" --exclude=./.git --exclude=./vendor --exclude=./composer.lock -cf - . | tar -C "$SUITE" -xf -
cd "$SUITE"

printf '| PHP | Version | Suite | Tests | Result |\n|---|---|---|---|---|\n' >> "$SUMMARY"

# package <name>: installs it, quietly.
package() {
    apt-get install -y -qq --no-install-recommends "$@" < /dev/null > /dev/null
}

for series in $SERIES_LIST; do
    resolved=""
    for ts in zts nts; do
        if [[ "$ts" == zts ]]; then
            php="php$series-zts"
            packages="php$series-zts"
        else
            php="php$series"
            # xml for the suite's runner; mbstring, curl and intl for the release's Composer.
            packages="php$series-cli php$series-xml php$series-mbstring php$series-curl php$series-intl"
            if [[ -z "$(apt-cache search --names-only "^php${series}-cli\$")" ]]; then
                printf '| %s nts | | | | not packaged for %s on this CPU |\n' "$series" "$VERSION_CODENAME" >> "$SUMMARY"
                continue
            fi
        fi

        echo "::group::PHP $series $ts"
        # shellcheck disable=SC2086 # one package per word
        package $packages

        # A cell that got another PHP would pass while testing nothing it claims to.
        version="$(PHP_SERIES="$series" PHP_TS="$ts" "$php" -r '
            $ts = PHP_ZTS ? "zts" : "nts";
            if (PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION !== getenv("PHP_SERIES") || $ts !== getenv("PHP_TS")) {
                fwrite(STDERR, "Expected PHP ".getenv("PHP_SERIES")." ".getenv("PHP_TS").", got ".PHP_VERSION." ".$ts.PHP_EOL);
                exit(1);
            }
            echo PHP_VERSION, ", ", PHP_INT_SIZE * 8, "-bit";')"
        echo "PHP $version $ts"

        extensions="$("$php" -r '
            $composer = json_decode(file_get_contents("composer.json"), true, 512, JSON_THROW_ON_ERROR);
            foreach (array_keys($composer["require-dev"] ?? []) as $package) {
                if (str_starts_with($package, "ext-")) {
                    echo substr($package, 4), PHP_EOL;
                }
            }')"
        if [[ "$ts" == zts ]]; then
            extensions+=$'\nparallel'
        fi
        while IFS= read -r name; do
            [[ -n "$name" ]] || continue
            package "$php-${name//_/-}"
            "$php" -r 'exit(extension_loaded($argv[1]) ? 0 : 1);' "$name" \
                || { echo "$php-${name//_/-} is installed and PHP $series $ts does not load $name" >&2; exit 1; }
        done <<< "$extensions"

        # One resolution per series; the other PHP of the series checks it can run what was resolved.
        if [[ -z "$resolved" ]]; then
            "$php" /usr/bin/composer update --prefer-stable --no-interaction --no-progress
            resolved=yes
        else
            "$php" /usr/bin/composer check-platform-reqs --no-interaction --quiet
        fi

        if [[ "$ts" == zts ]]; then
            "$php" -r '
                require "vendor/autoload.php";
                $probe = Voyager\IOPools\WorkerPools\Thread\ThreadSupport::probe();
                echo "Threads: ", $probe->reason, PHP_EOL;
                exit($probe->supported ? 0 : 1);' \
                || { echo "PHP $series zts cannot run a thread, so the thread route would go untested" >&2; exit 1; }
        fi

        suite_started=$SECONDS
        result=passed
        log="/work/suite-$series-$ts.log"
        timeout --signal=KILL "$SUITE_LIMIT" "$php" vendor/bin/pest --ci --colors=never 2>&1 | tee "$log" || result="the suite failed"
        tests="$(sed -nE 's/^ *Tests: *(.*)$/\1/p' "$log" | tail -1)"

        printf '| %s %s | %s | %s s | %s | %s |\n' "$series" "$ts" "$version" "$((SECONDS - suite_started))" "${tests:-no count printed}" "$result" >> "$SUMMARY"
        echo "::endgroup::"
        [[ "$result" == passed ]] || { echo "PHP $series $ts: $result" >&2; exit 1; }
    done
done

printf '\nThe whole job took %s s inside the container, the installs included.\n' "$((SECONDS - started))" >> "$SUMMARY"
