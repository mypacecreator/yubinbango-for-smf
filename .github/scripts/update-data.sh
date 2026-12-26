#!/usr/bin/env bash
#
# Update the bundled postal code data from the upstream yubinbango-data repository.
#
# Fails (without opening a pull request) when a file cannot be converted or when the
# upstream data is much smaller than the current data. Does nothing when upstream has
# not changed. No third-party actions are used.
#
# Environment:
#   GH_TOKEN           Token used to push and open the pull request (required unless DRY_RUN=1).
#   GITHUB_REPOSITORY  owner/repo of this repository (set by GitHub Actions).
#   UPSTREAM_URL       Upstream Git URL. Default: https://github.com/yubinbango/yubinbango-data.git
#   WORK_DIR           Scratch directory. Default: a new temporary directory.
#   DRY_RUN=1          Convert and report, but do not commit, push or open a pull request.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
UPSTREAM_URL="${UPSTREAM_URL:-https://github.com/yubinbango/yubinbango-data.git}"
WORK_DIR="${WORK_DIR:-$(mktemp -d)}"
BRANCH="auto/update-data"
cd "$ROOT"

meta() { php -r '$m = json_decode(file_get_contents($argv[1]), true); echo $m[$argv[2]];' "$1" "$2"; }

# Close the open update pull request, if any. Used when there is nothing to update any more
# (for example, upstream reverted the change that the pull request proposes).
retire_stale_pr() {
	local number
	number="$(gh pr list --head "$BRANCH" --state open --json number --jq '.[0].number // empty')"
	[ -n "$number" ] || return 0
	if [ "${DRY_RUN:-0}" = "1" ]; then
		echo "DRY_RUN: would close pull request #${number} because it is no longer needed."
		return 0
	fi
	gh pr close "$number" --delete-branch --comment "The upstream data now matches the bundled data (or is not newer than it), so this pull request is no longer needed. Closed automatically.

上流のデータが同梱データと同じ内容(または同梱データより古い状態)になったため、この PR は不要になりました。自動で閉じました。"
	echo "Closed pull request #${number}."
}

old_commit="$(meta data/meta.json upstream_commit)"
old_date="$(meta data/meta.json upstream_date)"
old_records="$(meta data/meta.json records)"

# 1. Fetch upstream and pin to the commit that was fetched.
git clone --quiet --depth 1 --branch gh-pages "$UPSTREAM_URL" "$WORK_DIR/upstream"
new_commit="$(git -C "$WORK_DIR/upstream" rev-parse HEAD)"
new_date="$(git -C "$WORK_DIR/upstream" log -1 --format=%cs)"

if [ "$new_commit" = "$old_commit" ]; then
	echo "Already up to date (upstream ${new_date}, ${new_commit})."
	retire_stale_pr
	exit 0
fi
if [[ "$new_date" < "$old_date" ]]; then
	echo "Upstream (${new_date}) is older than the bundled data (${old_date}). Nothing to do."
	retire_stale_pr
	exit 0
fi

# 2. Convert. This exits non-zero on a broken file or a large drop in records.
php bin/build-data.php "$WORK_DIR/upstream/data" --commit="$new_commit" --date="$new_date"

# 3. Skip when only the commit changed and no data file did.
if git diff --quiet -- data ':!data/meta.json' && [ -z "$(git ls-files --others --exclude-standard data)" ]; then
	echo "Upstream moved to ${new_commit}, but the postal code data is identical. No pull request."
	git checkout -- data/meta.json
	retire_stale_pr
	exit 0
fi

new_records="$(meta data/meta.json records)"
new_files="$(meta data/meta.json files)"
changed="$(git status --porcelain -- data ':!data/meta.json' | wc -l | tr -d ' ')"
delta=$((new_records - old_records))
sign=""; [ "$delta" -gt 0 ] && sign="+"

body="$(cat <<BODY
Upstream [yubinbango-data](https://github.com/yubinbango/yubinbango-data) has been updated. This pull request replaces the bundled postal code data (\`data/\`). It was created automatically by the "Update postal code data" workflow. Please review it, and merge and release it yourself.

| | Before | After |
|---|---|---|
| Upstream commit | \`${old_commit}\` | [\`${new_commit}\`](https://github.com/yubinbango/yubinbango-data/commit/${new_commit}) |
| Upstream date | ${old_date} | ${new_date} |
| Records | ${old_records} | ${new_records} (${sign}${delta}) |
| Data files | | ${new_files} (changed or added/removed: ${changed}) |

Checks done by the workflow: every file was converted and validated, and the total number of records did not drop by more than 10%.

Not done automatically: merging, changing the version, and releasing. Update the documentation (the reference date in \`README_ja.md\`) if needed.
BODY
)"

if [ "${DRY_RUN:-0}" = "1" ]; then
	echo "DRY_RUN: would open a pull request:"
	echo "$body"
	exit 0
fi

# 4. Commit, push and open (or refresh) the pull request.
git config user.name "github-actions[bot]"
git config user.email "41898282+github-actions[bot]@users.noreply.github.com"
git checkout -B "$BRANCH"
git add -A data
git commit --quiet -m "Update postal code data (upstream ${new_date})" -m "Upstream commit: ${new_commit}"
git push --force --quiet origin "$BRANCH"

existing="$(gh pr list --head "$BRANCH" --state open --json number --jq '.[0].number // empty')"
title="Update postal code data (upstream ${new_date})"
if [ -n "$existing" ]; then
	gh pr edit "$existing" --title "$title" --body "$body"
	echo "Updated pull request #${existing}."
else
	gh pr create --base main --head "$BRANCH" --title "$title" --body "$body"
fi
