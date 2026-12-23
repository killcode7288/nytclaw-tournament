<?php
/**
 * Leaderboard. Admins enter a finishing place and eliminations per match;
 * points are always worked out from those, so changing 'scoring' in config.php
 * updates every total.
 *
 * Stage: 0 = not started, 1 to N = that match is live, N + 1 = finished.
 */

function match_count(): int
{
    return (int) cfg('event.matches');
}

function stage(): int
{
    $value = run("SELECT value FROM settings WHERE name = 'stage'")->fetchColumn();
    return max(0, min(match_count() + 1, (int) $value));
}

function is_live(int $stage): bool
{
    return $stage >= 1 && $stage <= match_count();
}

function stage_name(int $stage): string
{
    if ($stage === 0) {
        return 'Not started';
    }
    return is_live($stage) ? "Match $stage is live" : 'Finished';
}

function scoring(): array
{
    return cfg('scoring') ?: ['placement' => [1 => 10, 2 => 8, 3 => 7, 4 => 6, 5 => 5, 10 => 3, 20 => 1], 'elimination' => 1];
}

/** 'placement' lists the last place that earns each amount: 10 => 3 means 6th to 10th earn 3. */
function placement_points(?int $place): int
{
    if ($place === null) {
        return 0;
    }
    $bands = scoring()['placement'];
    ksort($bands);
    foreach ($bands as $last => $points) {
        if ($place <= $last) {
            return (int) $points;
        }
    }
    return 0;
}

function ordinal(int $n): string
{
    $ends = ['th', 'st', 'nd', 'rd'];
    $tail = $n % 100;
    return $n . ($ends[($tail - 20) % 10] ?? $ends[$tail] ?? $ends[0]);
}

/** One line per scoring band, for showing to admins. */
function scoring_lines(): array
{
    $lines = [];
    $from = 1;
    $bands = scoring()['placement'];
    ksort($bands);
    foreach ($bands as $last => $points) {
        $lines[] = ($from === (int) $last ? ordinal($from) : ordinal($from) . ' to ' . ordinal((int) $last)) . ": $points";
        $from = $last + 1;
    }
    $lines[] = 'Each elimination: ' . scoring()['elimination'];
    return $lines;
}

/** Approved players with their scores, best first. 'rank' is null until a player has a score. */
function leaderboard(): array
{
    $players = [];
    foreach (run("SELECT id, username FROM registrations WHERE status = 'approved' ORDER BY id") as $p) {
        $players[(int) $p['id']] = [
            'id' => (int) $p['id'], 'username' => $p['username'], 'matches' => [],
            'total' => 0, 'wins' => 0, 'eliminations' => 0, 'last' => PHP_INT_MAX, 'rank' => null,
        ];
    }
    $each = (int) scoring()['elimination'];
    foreach (run('SELECT * FROM scores') as $s) {
        $id = (int) $s['player_id'];
        $match = (int) $s['match_no'];
        if (!isset($players[$id]) || $match > match_count()) {
            continue;
        }
        $place = $s['placement'] === null ? null : (int) $s['placement'];
        $kills = $s['eliminations'] === null ? null : (int) $s['eliminations'];
        $points = placement_points($place) + $each * (int) $kills;
        $players[$id]['matches'][$match] = ['placement' => $place, 'eliminations' => $kills, 'points' => $points];
        $players[$id]['total'] += $points;
        $players[$id]['eliminations'] += (int) $kills;
        $players[$id]['wins'] += $place === 1 ? 1 : 0;
        if ($match === match_count() && $place !== null) {
            $players[$id]['last'] = $place;
        }
    }

    // Ties: most wins, then most eliminations, then the better finish in the last match.
    $key = function (array $p): array {
        return [$p['matches'] ? 0 : 1, -$p['total'], -$p['wins'], -$p['eliminations'], $p['last']];
    };
    $players = array_values($players);
    usort($players, function ($a, $b) use ($key) {
        return [$key($a), $a['id']] <=> [$key($b), $b['id']];
    });
    foreach ($players as $i => $p) {
        if ($p['matches']) {
            $tied = $i > 0 && $key($players[$i - 1]) === $key($p);
            $players[$i]['rank'] = $tied ? $players[$i - 1]['rank'] : $i + 1;
        }
    }
    return $players;
}

/** Saves only the fields given, so two admins can work on the same player. */
function save_score(int $playerId, int $match, array $fields): array
{
    if ($match < 1 || $match > match_count()) {
        throw new UserError('That match does not exist.');
    }
    $limits = ['placement' => [1, 100, 'Finishing place must be a number from 1 to 100.'], 'eliminations' => [0, 99, 'Eliminations must be a number from 0 to 99.']];
    $values = [];
    foreach ($limits as $name => [$low, $high, $message]) {
        if (!array_key_exists($name, $fields)) {
            continue;
        }
        $text = trim((string) $fields[$name]);
        if ($text !== '' && (!preg_match('/^\d{1,3}$/', $text) || (int) $text < $low || (int) $text > $high)) {
            throw new UserError($message, $name);
        }
        $values[$name] = $text === '' ? null : (int) $text;
    }

    return locked(function () use ($playerId, $match, $values) {
        $player = run("SELECT username FROM registrations WHERE id = ? AND status = 'approved'", [$playerId])->fetch();
        if (!$player) {
            throw new UserError('That player is no longer approved. Refresh the page.');
        }
        if (isset($values['placement'])) {
            $other = run(
                "SELECT r.username FROM scores s JOIN registrations r ON r.id = s.player_id
                 WHERE s.match_no = ? AND s.placement = ? AND s.player_id <> ? AND r.status = 'approved'",
                [$match, $values['placement'], $playerId]
            )->fetchColumn();
            if ($other !== false) {
                throw new UserError("$other already has " . ordinal($values['placement']) . " in match $match. Change theirs first.", 'placement');
            }
        }
        $row = run('SELECT placement, eliminations FROM scores WHERE player_id = ? AND match_no = ?', [$playerId, $match])->fetch();
        $new = array_merge($row ?: ['placement' => null, 'eliminations' => null], $values);
        if ($new['placement'] === null && $new['eliminations'] === null) {
            run('DELETE FROM scores WHERE player_id = ? AND match_no = ?', [$playerId, $match]);
        } elseif ($row) {
            run('UPDATE scores SET placement = ?, eliminations = ? WHERE player_id = ? AND match_no = ?', [$new['placement'], $new['eliminations'], $playerId, $match]);
        } else {
            run('INSERT INTO scores (player_id, match_no, placement, eliminations) VALUES (?, ?, ?, ?)', [$playerId, $match, $new['placement'], $new['eliminations']]);
        }
        return ['username' => $player['username']];
    });
}

/** The public table. leaderboard.php sends this same piece again when the page refreshes itself. */
function show_leaderboard(): void
{
    $stage = stage();
    $live = is_live($stage);
    $players = leaderboard();
    ?>
<div id="board" data-live="<?= $live ? 1 : 0 ?>" data-stage="<?= $stage ?>">
  <div class="board-head">
    <h2>Leaderboard</h2>
    <p class="board-state<?= $live ? ' live' : '' ?>"><?= $live ? 'Live: match ' . $stage . ' of ' . match_count() : ($stage ? 'Final results' : 'Starts with match 1') ?></p>
  </div>
  <?php if (!$players): ?>
    <p>No players are confirmed yet. Players appear here once their payment is approved.</p>
  <?php else: ?>
  <table>
    <thead><tr>
      <th scope="col">Rank</th><th scope="col">Player</th>
      <?php for ($m = 1; $m <= match_count(); $m++): ?><th scope="col" class="match" abbr="Match <?= $m ?>">M<?= $m ?></th><?php endfor; ?>
      <th scope="col" class="num">Elims</th><th scope="col" class="num">Points</th>
    </tr></thead>
    <tbody>
    <?php foreach ($players as $p): $rank = $stage ? $p['rank'] : null; ?>
      <tr<?= $rank && $rank <= 3 ? ' class="top' . $rank . '"' : '' ?>>
        <td class="rank"><?= $rank ?? '–' ?></td>
        <th scope="row"><?= e($p['username']) ?></th>
        <?php for ($m = 1; $m <= match_count(); $m++): ?><td class="match"><?= $stage && isset($p['matches'][$m]) ? $p['matches'][$m]['points'] : '–' ?></td><?php endfor; ?>
        <td class="num"><?= $stage ? $p['eliminations'] : '–' ?></td>
        <td class="num total"><?= $stage ? $p['total'] : '–' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
    <?php
}
