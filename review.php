<?php
declare(strict_types=1);
$import = ['auth', 'csrf', 'view', 'html', 'text', 'writ', 'block', 'user', 'notify'];
require __DIR__ . '/lib/boot.php';
$app->auth->requireUser();
if (!$app->auth->atLeast('editor')) {
    $app->redirect('');
}
$wid = (int) ($_GET['w'] ?? $_POST['writ_id'] ?? 0);
$w = $wid ? $app->writ->find($wid) : null;
if (!$w) {
    $app->redirect('editor.php');
}

$fields = function () use ($w): array {
    $score = $_POST['score'] ?? '';
    return [
        'block_id' => (int) ($_POST['block'] ?? $w['block_id']),
        'title' => clean_title($_POST['title'] ?? $w['title']),
        'work' => clean_title($_POST['work'] ?? $w['work']),
        'notes' => clean_body($_POST['notes'] ?? $w['notes']),
        'edits' => clean_body($_POST['edits'] ?? $w['edits']),
        'edits_wordcount' => wordcount($_POST['edits'] ?? $w['edits'] ?? ''),
        'edit_notes' => clean_body($_POST['edit_notes'] ?? $w['edit_notes']),
        'scoring' => clean_body($_POST['scoring'] ?? $w['scoring']),
        'score' => $score === '' ? null : (int) $score,
        'outof' => (int) ($_POST['outof'] ?? ($w['outof'] ?: 100)),
    ];
};

$ds = (string) $w['draft_status'];
$es = (string) $w['edits_status'];
$peek = $app->writ->isPeek($w);

$browserHold = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $app->csrf->check() && !$peek) {
    $f = $fields();
    $writerId = (int) $w['writer_id'];
    $act = '';
    $ok = false;
    if (isset($_POST['submit_edits'])) {
        $act = 'Not submitted.';
        $ok = $app->writ->submitReview($wid, $f);
    } elseif (isset($_POST['submit_redraft'])) {
        $act = 'Not redrafted.';
        $ok = $app->writ->sendRedraft($wid, $f);
    } elseif (isset($_POST['submit_scoring'])) {
        $act = 'Not scored.';
        $ok = $app->writ->score($wid, $f);
    }
    if ($act !== '' && $ok) {
        if (isset($_POST['submit_edits'])) {
            $app->notify->send($writerId, 'edited_writ', 'Your writ was reviewed', 'writ.php?w=' . $wid);
            $app->notify->toObserversOf($writerId, 'edited_writ', 'Writ reviewed', 'writ.php?w=' . $wid);
        } elseif (isset($_POST['submit_redraft'])) {
            $app->notify->send($writerId, 'redraft_writ', 'Redraft requested — start from the editor version', 'writ.php?w=' . $wid);
        } else {
            $app->notify->send($writerId, 'scored_writ', 'Your writ was scored', 'writ.php?w=' . $wid);
            $app->notify->toObserversOf($writerId, 'scored_writ', 'Writ scored', 'writ.php?w=' . $wid);
        }
        $app->redirect('editor.php');
    }
    if ($act !== '') {
        $item = [
            'kind' => 'writ',
            'id' => $wid,
            'title' => (string) $f['title'],
            'href' => 'review.php?w=' . $wid,
            'warning' => 'Saved in this browser until the database connection is restored, then try again.',
            'fields' => $f,
        ];
        browser_save_remember($item);
        $browserHold = msg_error($act) . msg_warning($item['warning']) . browser_save_script($item);
        $w = array_merge($w, [
            'title' => $f['title'],
            'work' => $f['work'],
            'notes' => $f['notes'],
            'edits' => $f['edits'],
            'edit_notes' => $f['edit_notes'],
            'scoring' => $f['scoring'],
            'score' => $f['score'],
            'outof' => $f['outof'],
        ]);
    }
}

$writer = $app->user->find((int) $w['writer_id']);

$app->view->start('Review', 'ewrits', 'editor');
if ($browserHold !== '') {
    echo $browserHold;
}
echo '<p class="save-row">' . history_button($app->writ->hasHistory($w), 'history.php?w=' . $wid) . '</p>';
echo '<p class="sans">Writer: ' . h($writer['name'] ?? '') . '</p>';
echo writ_times($w);
if ($w['kind'] === 'test') {
    echo '<p class="sans">This is a test. Auto-score: ' . h((string) $w['test_auto_score']) . '/' . h((string) $w['outof']) . '</p>';
}
echo '<form id="editsform" method="post" data-browser-kind="writ" data-browser-id="' . (int) $wid . '" onsubmit="offNavWarn();">' . $app->csrf->field();
echo '<input type="hidden" name="writ_id" value="' . $wid . '">';
echo '<input type="hidden" name="reviewed_writer_id" value="' . (int) $w['writer_id'] . '">';

if ($peek) {
    echo '<p class="sans notice">Not submitted yet. You can leave editor notes, not a revision.</p>';
    if (trim((string) ($w['instructions'] ?? '')) !== '') {
        echo '<h4 class="review">Instructions</h4><section class="writcontent remarks">' . nl_text($w['instructions']) . '</section>';
    }
    echo '<h3 class="lt">' . h($w['work']) . ' — ' . h($w['title']) . '</h3>';
    echo '<h4 class="review">Writer draft</h4><section class="writcontent draft">' . nl_text($w['draft']) . '</section>';
    echo '<p class="sans">Word count: ' . (int) $w['draft_wordcount'] . '</p>';
    if ((string) $w['notes'] !== '') {
        echo '<h4 class="review">Writer notes</h4><section class="writcontent notes">' . nl_text($w['notes']) . '</section>';
    }
    echo '<input type="hidden" name="peek" value="1">';
    echo '<p class="sans">Editor notes</p>';
    echo '<textarea name="edit_notes" class="writingBox" rows="4" onchange="onNavWarn()">' . h($w['edit_notes']) . '</textarea>';
    echo '<p class="save-row"><button type="button" class="lt_button" title="Save (Ctrl + S)" onclick="pwAjaxForm(\'editsform\',\'ajax/save-review.php\',\'ajax_changes\');offNavWarn();">Save</button> ';
    echo '<span id="ajax_changes"></span></p>';
    echo '</form>';
    echo '<script>pwBindSave("editsform","ajax/save-review.php","ajax_changes");</script>';
    $app->view->end();
    exit;
}

if (trim((string) ($w['instructions'] ?? '')) !== '') {
    echo '<h4 class="review">Instructions</h4><section class="writcontent remarks">' . nl_text($w['instructions']) . '</section>';
}
echo '<p class="sans">Work</p>';
echo '<input name="work" class="writ-line" value="' . h($w['work']) . '">';
echo '<p class="sans">Title</p>';
echo '<input name="title" class="writ-line" value="' . h($w['title']) . '">';
echo '<h4 class="review">Writer draft</h4><section class="writcontent draft">' . nl_text($w['draft']) . '</section>';
echo '<p class="sans">Word count: ' . (int) $w['draft_wordcount'] . '</p>';
echo '<p class="save-row"><button type="button" class="lt_button" title="Save (Ctrl + S)" onclick="pwAjaxForm(\'editsform\',\'ajax/save-review.php\',\'ajax_changes\');offNavWarn();">Save</button> ';
echo '<span id="wordCount" class="wordCounter"></span> <span id="ajax_changes"></span></p>';
echo '<p class="sans">Editor revision</p>';
echo '<textarea name="edits" id="writingArea" class="writingBox" rows="12" cols="82" onchange="onNavWarn()">' . h($w['edits'] ?: $w['draft']) . '</textarea>';
echo '<p class="sans">Edit notes</p>';
echo '<textarea name="edit_notes" class="writingBox" rows="4">' . h($w['edit_notes']) . '</textarea>';
echo '<p class="sans">Scoring remarks</p>';
echo '<textarea name="scoring" class="writingBox" rows="3">' . h($w['scoring']) . '</textarea>';
echo '<p class="sans">Score</p>';
echo '<input name="score" type="number" min="0" max="1000" value="' . h((string) $w['score']) . '"> / <input name="outof" type="number" value="' . h((string) ($w['outof'] ?: 100)) . '">';
echo '<p class="pw-confirm-row">' . confirm_writ('submit_edits', 'Submit edits', 'Confirm submit edits');
echo confirm_writ('submit_redraft', 'Redraft', 'Confirm redraft');
echo confirm_writ('submit_scoring', 'Score now', 'Confirm score') . '</p>';
echo '<p class="sans">Notes</p>';
echo '<textarea name="notes" class="writingBox" rows="3">' . h($w['notes']) . '</textarea>';
echo '<input type="hidden" name="save_edit" value="1">';
echo '</form>';
echo comments_markup($app->writ->comments($wid), $wid, false, $app->auth->id(), $app->csrf->token());
echo '<script>pwWord("writingArea","wordCount","wordCountInput");pwBindSave("editsform","ajax/save-review.php","ajax_changes");</script>';
$app->view->end();
