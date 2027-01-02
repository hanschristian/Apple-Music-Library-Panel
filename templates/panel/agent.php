<?php
/**
 * @var array{at: int, version: string}|null $seen last time that the agent asked
 * @var bool $isHere
 * @var bool $isOld
 * @var bool $isPaused
 * @var array{state: string, detail: array<string, mixed>, updated_at: int}|null $sync
 * @var array<string, array{state: string, detail: array<string, mixed>, updated_at: int}> $jobs by kind
 * @var string $fanart key
 * @var bool $isSafe
 * @var bool $hasFolders
 */
use MusicLibrary\Storage\AgentStore;

$news = function (?array $job) use ($form): string {
    if ($job === null) {
        return $form->t('agent.never_done');
    }
    $detail = $job['detail'];
    $values = array_map(fn (mixed $v): string => is_string($v) ? $v : $this->text->number($v, is_float($v) ? 1 : 0), $detail);
    if (isset($detail['date'])) {
        $values['date'] = $this->text->date((int) strtotime("{$detail['date']} 12:00"));
    }
    $code = $detail['code'] ?? 'unexpected';
    $text = match (true) {
        $job['state'] === 'waiting' => $form->t('agent.waiting'),
        $job['state'] === 'failed' => $form->t(
            $this->text->has("panel.agent.problems.$code") ? "agent.problems.$code" : 'agent.problems.unexpected',
            $values + ['message' => $code]
        ),
        isset($detail['songs']) => $form->t('agent.sync', $values),
        isset($detail['checked']) => $form->t('agent.looked', $values),
        isset($detail['step']) => $form->t("agent.$detail[step]", $values),
        isset($detail['albums']) => $form->t('agent.matched', $values),
        default => $form->t('agent.running'),
    };
    return ($job['state'] === 'running' ? '<strong>' . $form->t('agent.running') . '</strong> ' : '')
        . $this->abbr(html_entity_decode($text, ENT_QUOTES)) . ' <span class="detail">' . $this->time($job['updated_at']) . '</span>';
};
$button = fn (string $action, string $text, array $fields = [], string $class = ''): string => $form->open($action, 'data-live')
    . implode('', array_map($form->hidden(...), array_keys($fields), $fields)) . $form->button($text, trim("minor $class")) . '</form>';
?>
<section class="card" aria-labelledby="agent_state-h"><?= $form->head('agent_state') ?>
<?php if ($seen === null): ?>
<p><?= $form->t('agent.never') ?></p>
<p><a class="btn minor" href="<?= $this->url('admin/help/') ?>" title="<?= $form->t('nav_titles.help') ?>"><?= $form->t('nav.help') ?></a></p>
<?php else: ?>
<p><strong><?= $isPaused ? $form->t('agent.paused') : ($isHere ? $form->t('agent.connected') : $form->t('agent.away', ['date' => $this->text->dateTime($seen['at'])])) ?></strong> <span class="detail"><?= $form->t('agent.version', ['version' => $seen['version']]) ?></span></p>
<?php if ($isOld): ?>
<p><?= $form->t('agent.old') ?></p>
<?php endif ?>
<p><?= $news($sync) ?></p>
<?php if ($sync !== null && ($sync['detail']['left_out'] ?? 0) > 0): ?>
<p class="hint"><?= $form->t('agent.left_out', ['n' => $this->text->number($sync['detail']['left_out'])]) ?></p>
<?php endif ?>
<div class="inline">
<?php if (($sync['detail']['code'] ?? '') === 'many_missing'): ?>
<?= $button('accept', 'accept', class: 'danger') ?>
<?php endif ?>
<?= $button('job', 'sync', ['kind' => 'sync'], 'primary') ?>
<?= $isPaused ? $button('resume', 'resume') : $button('pause', 'pause') ?>
</div>
<?php endif ?>
</section>
<section class="card" aria-labelledby="agent_download-h"><?= $form->head('agent_download') ?>
<?php if (!$isSafe): ?>
<p class="error"><?= $this->abbr($this->text->t('panel.agent.not_https')) ?></p>
<?php endif ?>
<?php if (!$hasFolders): ?>
<p class="error"><?= $form->t('agent.no_folders') ?></p>
<?php endif ?>
<p><a class="btn primary" href="<?= $this->url('admin/agent/?file=agent') ?>" title="<?= $form->t('agent.download_title') ?>" download><?= $form->t('agent.download_button') ?></a> <a class="btn" href="<?= $this->url('admin/help/') ?>" title="<?= $form->t('nav_titles.help') ?>"><?= $form->t('nav.help') ?></a></p>
<p class="hint"><?= $form->t('agent.secret') ?></p>
<details><summary title="<?= $form->t('buttons.new_token_title') ?>"><?= $form->t('agent.replace') ?></summary>
<p><?= $form->t('agent.replace_help') ?></p>
<?= $button('token', 'new_token', class: 'danger') ?>
</details>
</section>
<section class="card" aria-labelledby="agent_jobs-h"><?= $form->head('agent_jobs') ?>
<ul class="jobs">
<?php foreach (array_diff(AgentStore::JOBS, ['sync']) as $kind): ?>
<li><div><h3><?= $form->t("agent.jobs.$kind") ?></h3><p><?= $news($jobs[$kind] ?? null) ?></p></div><?= $button('job', 'run_job', ['kind' => $kind]) ?></li>
<?php endforeach ?>
</ul>
<?= $form->open('fanart', 'data-live', 'inline') ?><?= $form->input('key', 'agent.fanart', $fanart, ['maxlength' => 32, 'autocomplete' => 'off', 'spellcheck' => 'false']) ?><?= $form->button('save', 'minor') ?></form>
</section>
