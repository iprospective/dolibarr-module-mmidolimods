<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    modules.php
 * \ingroup mmidolimods
 * \brief   The modules installed outside the core: how each one is installed, its repository and the
 *          version it could move to, those to reactivate after an update; then the modules the
 *          repositories offer that are not installed.
 */
// Load Dolibarr environment (the standard way of the ModuleBuilder: also works when the module is a symbolic link)
$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
if (!$res && file_exists("../main.inc.php")) {
	$res = @include "../main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}
require_once __DIR__.'/lib/mmidolimods.lib.php';
require_once __DIR__.'/class/dolimodsinventory.class.php';
require_once __DIR__.'/class/dolimodsinstaller.class.php';

/** @var Conf $conf */
/** @var DoliDB $db */
/** @var Translate $langs */
/** @var User $user */

$langs->loadLangs(array('admin', 'mmidolimods@mmidolimods'));
if (!$user->admin) {
	accessforbidden();
}
$action = GETPOST('action', 'aZ09');
$module = strtolower(GETPOST('module', 'aZ09'));
$inventory = new DoliModsInventory($db);

if ('confirm_reactivate' === $action && GETPOST('confirm', 'alpha') === 'yes') {
	$r = $inventory->reactivate($module);
	if ($r['ok']) {
		setEventMessages($langs->trans('MMIDoliModsReactivated', $module), null);
	} else {
		setEventMessages($langs->trans('MMIDoliModsReactivateFailed', $module), array_map(array($langs, 'trans'), $r['errors']), 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}
if ('confirm_disableorphan' === $action && GETPOST('confirm', 'alpha') === 'yes') {
	if ($inventory->disableOrphan($module)) {
		setEventMessages($langs->trans('MMIDoliModsOrphanDisabled', $module), null);
	} else {
		setEventMessages($langs->trans('Error'), null, 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}
if ('settrack' === $action) {
	$repo = GETPOST('repository', 'int');
	$track = GETPOST('track_'.$module, 'alphanohtml');
	$track = in_array($track, array('stable', ''), true) ? 'stable' : $track;
	if ($inventory->setTracking($module, '' === $repo ? null : (int) $repo, $track, GETPOST('method', 'aZ09') ?: 'auto')) {
		setEventMessages($langs->trans('SetupSaved'), null);
	} else {
		setEventMessages($langs->trans('ErrorBadValueForParameter', $track, 'track'), null, 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF'].'#mod-'.$module);
	exit;
}

$repositories = DoliModsRepository::fetchAll($db, true);
$overview = $inventory->overview($repositories, 'refresh' === $action);

// install or update: the version shown on the page, from the repository it comes from
if ('confirm_install' === $action && GETPOST('confirm', 'alpha') === 'yes') {
	$installed = isset($overview['installed'][$module]) ? $overview['installed'][$module] : null;
	$entry = null;
	if (null !== $installed && null !== $installed['match'] && null !== $installed['target']) {
		$entry = array('repository' => $installed['match']['repository'], 'module' => $installed['match']['module'], 'target' => $installed['target']);
	} else {
		foreach ($overview['available'] as $a) {
			if ($a['module']['name'] === $module && null !== $a['target'] && (int) $a['repository'] === (int) GETPOST('repository', 'int')) {
				$entry = $a;
			}
		}
	}
	$installer = new DoliModsInstaller($db);
	$installer->force = in_array(GETPOST('force', 'alpha'), array('on', '1', 'true'), true); // the checkbox of the dialog sends « on »
	if (null === $entry) {
		setEventMessages($langs->trans('MMIDoliModsErrorNothingToInstall'), null, 'errors');
	} elseif ($installer->install($module, $entry['module'], $entry['target'], $repositories[$entry['repository']], $installed, null !== $installed ? $installed['tracking']['method'] : 'auto')) {
		$msg = $langs->trans(null !== $installed ? 'MMIDoliModsUpdated' : 'MMIDoliModsInstalled', $module, (string) (null !== $entry['target']['version'] ? $entry['target']['version'] : $entry['target']['ref']));
		setEventMessages($msg, array_map('dol_escape_htmltag', $installer->log), 'mesgs');
		if (null !== $installed && $installed['enabled']) {
			setEventMessages($langs->trans('MMIDoliModsThinkReactivate', $module), null, 'warnings');
		}
	} else {
		setEventMessages($langs->trans('MMIDoliModsInstallFailed', $module).' : '.$langs->trans($installer->error), array_map('dol_escape_htmltag', $installer->log), 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF'].'#mod-'.$module);
	exit;
}
if ('confirm_restore' === $action && GETPOST('confirm', 'alpha') === 'yes' && isset($overview['installed'][$module])) {
	$installer = new DoliModsInstaller($db);
	if ($installer->restore($overview['installed'][$module], GETPOST('backup', 'alphanohtml'))) {
		setEventMessages($langs->trans('MMIDoliModsRestored', $module), null);
	} else {
		setEventMessages($langs->trans('MMIDoliModsRestoreFailed', $module).' : '.$langs->trans($installer->error), null, 'errors');
	}
	header('Location: '.$_SERVER['PHP_SELF'].'#mod-'.$module);
	exit;
}
$lastVersions = array();
if ('checkurls' === $action) {
	foreach ($overview['installed'] as $name => $m) {
		if (null !== $m['url_last_version']) {
			$lastVersions[$name] = DoliModsInventory::lastVersionFromUrl($m['url_last_version']);
		}
	}
}

$form = new Form($db);
llxHeader('', $langs->trans('MMIDoliModsMenu'), '', '', 0, 0, '', '', '', 'mod-mmidolimods page-modules');
print load_fiche_titre($langs->trans('MMIDoliModsMenu'), '', 'technic');
print dol_get_fiche_head(mmidolimods_prepare_head(), 'modules', '', -1, 'technic');

if ('install' === $action) {
	$what = isset($overview['installed'][$module]) ? 'MMIDoliModsConfirmUpdate' : 'MMIDoliModsConfirmInstall';
	// a module under git can be updated over its local changes, set aside in a stash first
	$questions = array();
	if (isset($overview['installed'][$module]) && null !== $overview['installed'][$module]['git']) {
		$questions[] = array('type' => 'checkbox', 'name' => 'force', 'label' => $langs->trans('MMIDoliModsForceUpdate'), 'value' => 0);
	}
	print $form->formconfirm($_SERVER['PHP_SELF'].'?module='.urlencode($module).'&repository='.((int) GETPOST('repository', 'int')), $langs->trans(isset($overview['installed'][$module]) ? 'MMIDoliModsUpdate' : 'MMIDoliModsInstall'), $langs->trans($what, $module, dol_escape_htmltag(GETPOST('version', 'alphanohtml'))), 'confirm_install', $questions, 0, 1);
}
if ('restore' === $action) {
	$backup = GETPOST('backup', 'alphanohtml');
	print $form->formconfirm($_SERVER['PHP_SELF'].'?module='.urlencode($module).'&backup='.urlencode($backup), $langs->trans('MMIDoliModsRestore'), $langs->trans('MMIDoliModsConfirmRestore', $module, dol_escape_htmltag($backup)), 'confirm_restore', '', 0, 1);
}
if ('disableorphan' === $action) {
	print $form->formconfirm($_SERVER['PHP_SELF'].'?module='.urlencode($module), $langs->trans('MMIDoliModsDisableOrphan'), $langs->trans('MMIDoliModsConfirmDisableOrphan', $module), 'confirm_disableorphan', '', 0, 1);
}
if ('reactivate' === $action) {
	print $form->formconfirm($_SERVER['PHP_SELF'].'?module='.urlencode($module), $langs->trans('MMIDoliModsReactivate'), $langs->trans('MMIDoliModsConfirmReactivate', $module), 'confirm_reactivate', '', 0, 1);
}
foreach ($overview['errors'] as $id => $err) {
	print info_admin($langs->trans('MMIDoliModsIndexError', dol_escape_htmltag($repositories[$id]->label.' — '.$err)), 0, 0, 'warning');
}
if (empty($repositories)) {
	print info_admin($langs->trans('MMIDoliModsNoRepositoryYet', dol_buildpath('/mmidolimods/admin/setup.php', 1)));
}

$toReactivate = array_filter($overview['installed'], function ($m) {
	return $m['needs_reactivation'];
});
$updates = array_filter($overview['installed'], function ($m) {
	return $m['update'];
});
print '<div class="inline-block">'.$langs->trans('MMIDoliModsSummary', count($overview['installed']), count($updates), count($toReactivate), count($overview['available'])).'</div>';
print '<div class="inline-block floatright"><a class="butAction small" href="'.$_SERVER['PHP_SELF'].'?action=refresh&token='.newToken().'">'.$langs->trans('MMIDoliModsRefresh').'</a>'
	.'<a class="butAction small" href="'.$_SERVER['PHP_SELF'].'?action=checkurls&token='.newToken().'" title="'.dol_escape_htmltag($langs->trans('MMIDoliModsCheckUrlsHelp')).'">'.$langs->trans('MMIDoliModsCheckUrls').'</a></div><br><br>';

// « 1.2.0 », or « 1.0 (5dadcf4) » when a channel moves without changing its number
$newVersion = function ($m) {
	$t = $m['target'];
	if (null === $t) {
		return '';
	}
	$v = null !== $t['version'] ? (string) $t['version'] : (string) $t['ref'];
	if (null !== $t['commit'] && (null === $t['version'] || 0 === DoliModsLogic::compareVersions($v, (string) $m['version']))) {
		$v .= ' ('.substr($t['commit'], 0, 7).')';
	}

	return $v;
};
$trackLabel = function ($t) use ($langs) {
	if ('' === $t || 'stable' === $t) {
		return $langs->trans('MMIDoliModsTrackStable');
	}

	return 0 === strpos($t, 'channel:') ? $langs->trans('MMIDoliModsTrackChannel', substr($t, 8)) : $langs->trans('MMIDoliModsTrackRef', substr($t, 4));
};

print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th>'.$langs->trans('Module').'</th><th>'.$langs->trans('Version').'</th><th>'.$langs->trans('MMIDoliModsInstalledAs').'</th><th>'.$langs->trans('MMIDoliModsRepository').'</th><th>'.$langs->trans('MMIDoliModsFollows').'</th><th>'.$langs->trans('MMIDoliModsAvailable').'</th><th class="center">'.$langs->trans('Status').'</th><th></th></tr>';
foreach ($overview['installed'] as $name => $m) {
	print '<tr class="oddeven" id="mod-'.dol_escape_htmltag($name).'">';
	print '<td><span class="bold">'.dol_escape_htmltag($m['label']).'</span>'
		.($m['enabled'] && null !== $m['setup_url'] ? ' <a href="'.dol_escape_htmltag($m['setup_url']).'" title="'.$langs->trans('Setup').'">'.img_picto($langs->trans('Setup'), 'setup').'</a>' : '')
		.'<br><span class="opacitymedium small">'.dol_escape_htmltag($name).' · n° '.((int) $m['numero']).'</span></td>';
	print '<td>'.dol_escape_htmltag($m['version']).($m['last_activation'] && $m['needs_reactivation'] ? '<br><span class="opacitymedium small">'.$langs->trans('MMIDoliModsActivatedAs', dol_escape_htmltag($m['last_activation'])).'</span>' : '')
		.(null !== $m['need_dolibarr'] ? '<br><span class="opacitymedium small">'.$langs->trans('MMIDoliModsCompat', '≥ '.$m['need_dolibarr']).'</span>' : '').'</td>';
	// how it is installed
	$g = $m['git'];
	if (null !== $g) {
		$at = $g['tag'] ? $g['tag'] : ($g['branch'] ? $g['branch'] : substr((string) $g['commit'], 0, 8));
		print '<td>'.$langs->trans('MMIDoliModsGit'.ucfirst($g['kind'])).' <span class="badge">'.dol_escape_htmltag((string) $at).'</span>'.($g['remote'] ? '<br><span class="opacitymedium small tdoverflowmax300 inline-block" title="'.dol_escape_htmltag($g['remote']).'">'.dol_escape_htmltag($g['remote']).'</span>' : '').'</td>';
	} else {
		print '<td>'.$langs->trans('MMIDoliModsFiles').(!$m['writable'] ? ' <span class="warning" title="'.dol_escape_htmltag($langs->trans('MMIDoliModsNotWritable')).'">'.img_warning().'</span>' : '').'</td>';
	}
	// repository and what it follows
	if (null !== $m['match']) {
		$repo = $repositories[$m['match']['repository']];
		print '<td>'.dol_escape_htmltag($repo->label).'<br><span class="opacitymedium small">'.$langs->trans('MMIDoliModsMatchedBy'.ucfirst($m['match']['by'])).'</span></td>';
		print '<td><form method="POST" action="'.$_SERVER['PHP_SELF'].'" class="inline-block"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="settrack"><input type="hidden" name="module" value="'.dol_escape_htmltag($name).'"><input type="hidden" name="repository" value="'.((int) $m['match']['repository']).'">';
		$options = array('stable' => $langs->trans('MMIDoliModsTrackStable'));
		foreach (array_keys($m['match']['module']['channels']) as $c) {
			$options['channel:'.$c] = $langs->trans('MMIDoliModsTrackChannel', $c);
		}
		foreach ($m['match']['module']['releases'] as $r) {
			if (null !== $r['ref']) {
				$options['ref:'.$r['ref']] = $langs->trans('MMIDoliModsTrackRef', $r['ref']);
			}
		}
		$current = '' === $m['tracking']['track'] ? 'stable' : $m['tracking']['track'];
		if (!isset($options[$current])) {
			$options[$current] = $trackLabel($current);
		}
		print $form->selectarray('track_'.$name, $options, $current, 0, 0, 0, 'onchange="this.form.submit()"', 0, 0, 0, '', 'minwidth100', 0);
		print '</form></td>';
		$t = $m['target'];
		if (null === $t) {
			$channels = array_keys($m['match']['module']['channels']);
			$hint = ('stable' === $current && empty($m['match']['module']['releases']) && !empty($channels)) ? $langs->trans('MMIDoliModsNoStableTryChannel', implode(', ', $channels)) : $langs->trans('MMIDoliModsNoCompatibleVersion');
			print '<td><span class="opacitymedium">'.dol_escape_htmltag($hint).'</span></td>';
		} else {
			$label = null !== $t['version'] ? $t['version'] : $t['ref'];
			$compat = DoliModsLogic::compatLabel($t, $m['match']['module']);
			print '<td>'.dol_escape_htmltag((string) $label).($t['commit'] ? ' <span class="opacitymedium small">'.dol_escape_htmltag(substr($t['commit'], 0, 8)).'</span>' : '')
				.('' !== $compat ? '<br><span class="small '.(!$t['compatible'] ? 'error' : 'opacitymedium').'">'.$langs->trans('MMIDoliModsCompat', $compat).'</span>' : '').'</td>';
		}
	} else {
		$remote = isset($lastVersions[$name]) ? $lastVersions[$name] : null;
		print '<td><span class="opacitymedium">'.$langs->trans('MMIDoliModsInNoRepository').'</span></td><td></td>';
		print '<td>'.(null !== $remote ? dol_escape_htmltag($remote).' <span class="opacitymedium small">('.$langs->trans('MMIDoliModsFromUrlLastVersion').')</span>' : '').'</td>';
	}
	// status
	$badges = array();
	if (!$m['enabled']) {
		$badges[] = '<span class="badge badge-status0">'.$langs->trans('Disabled').'</span>';
	}
	$fromUrl = isset($lastVersions[$name]) && null !== $lastVersions[$name] && '' !== $m['version'] && DoliModsLogic::compareVersions($lastVersions[$name], $m['version']) > 0;
	if ($m['update'] || $fromUrl) {
		// the version it would move to: its number, and its commit when the number does not change (a channel)
		$to = $fromUrl && !$m['update'] ? (string) $lastVersions[$name] : $newVersion($m);
		$badges[] = '<span class="badge badge-status1" title="'.dol_escape_htmltag($langs->trans('MMIDoliModsUpdateAvailable')).'">'.dol_escape_htmltag($m['version'].' → '.$to).'</span>';
	}
	if ($m['needs_reactivation']) {
		$badges[] = '<span class="badge badge-status8" title="'.dol_escape_htmltag($langs->trans('MMIDoliModsNeedsReactivationHelp', (string) $m['last_activation'], $m['version'])).'">'.$langs->trans('MMIDoliModsNeedsReactivation').'</span>';
	}
	if (empty($badges)) {
		$badges[] = '<span class="badge badge-status4">'.$langs->trans('MMIDoliModsUpToDate').'</span>';
	}
	print '<td class="center">'.implode(' ', $badges).'</td>';
	$buttons = '';
	if ($m['update'] && null !== $m['target'] && !$m['target']['compatible']) {
		$buttons .= '<span class="badge badge-status8" title="'.dol_escape_htmltag($langs->trans('MMIDoliModsNotCompatible')).'">'.$langs->trans('MMIDoliModsIncompatible').'</span>';
	} elseif ($m['update'] && null !== $m['target'] && ($m['writable'] || null !== $m['git'])) {
		$v = null !== $m['target']['version'] ? $m['target']['version'] : $m['target']['ref'];
		$buttons .= '<a class="butAction small" href="'.$_SERVER['PHP_SELF'].'?action=install&module='.urlencode($name).'&version='.urlencode($newVersion($m)).'&token='.newToken().'">'.$langs->trans('MMIDoliModsUpdateTo', dol_escape_htmltag($newVersion($m))).'</a>';
	}
	if ($m['needs_reactivation']) {
		$buttons .= '<a class="butAction small" href="'.$_SERVER['PHP_SELF'].'?action=reactivate&module='.urlencode($name).'&token='.newToken().'">'.$langs->trans('MMIDoliModsReactivate').'</a>';
	}
	if (null === $m['git']) {
		foreach (array_slice(DoliModsInstaller::backups($name), 0, 1, true) as $b => $date) {
			$buttons .= '<br><a class="small" href="'.$_SERVER['PHP_SELF'].'?action=restore&module='.urlencode($name).'&backup='.urlencode($b).'&token='.newToken().'" title="'.dol_escape_htmltag($b).'">'.$langs->trans('MMIDoliModsRestoreTo', dol_print_date($date, 'dayhour')).'</a>';
		}
	}
	print '<td class="right nowraponall">'.$buttons.'</td>';
	print '</tr>';
}
if (empty($overview['installed'])) {
	print '<tr class="oddeven"><td colspan="8"><span class="opacitymedium">'.$langs->trans('MMIDoliModsNoModuleInstalled').'</span></td></tr>';
}
print '</table></div>';

// the modules enabled whose code is not there: their menus lead to missing pages
$orphans = $inventory->orphans();
if (!empty($orphans)) {
	$where = array();
	foreach ($overview['available'] as $a) {
		if (!isset($where[$a['module']['name']])) {
			$where[$a['module']['name']] = $a;
		}
	}
	print '<br>'.load_fiche_titre($langs->trans('MMIDoliModsOrphans').' <span class="badge badge-status8">'.count($orphans).'</span>', '', '');
	print '<div class="opacitymedium marginbottomonly">'.$langs->trans('MMIDoliModsOrphansHelp').'</div>';
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
	print '<tr class="liste_titre"><th>'.$langs->trans('Module').'</th><th>'.$langs->trans('MMIDoliModsOrphanCode').'</th><th>'.$langs->trans('MMIDoliModsAvailable').'</th><th></th></tr>';
	foreach ($orphans as $name => $o) {
		$a = isset($where[$name]) ? $where[$name] : null;
		print '<tr class="oddeven"><td><span class="bold">'.dol_escape_htmltag($name).'</span><br><span class="opacitymedium small">'.dol_escape_htmltag($o['const']).'</span></td>';
		print '<td>'.$langs->trans('empty' === $o['folder'] ? 'MMIDoliModsOrphanEmpty' : 'MMIDoliModsOrphanMissing').'</td>';
		print '<td>'.(null !== $a && null !== $a['target'] ? dol_escape_htmltag((string) (null !== $a['target']['version'] ? $a['target']['version'] : $a['target']['ref'])) : '<span class="opacitymedium">'.$langs->trans('MMIDoliModsInNoRepository').'</span>').'</td>';
		print '<td class="right nowraponall">';
		if (null !== $a && null !== $a['target'] && $a['target']['compatible']) {
			print '<a class="butAction small" href="'.dol_buildpath('/mmidolimods/search.php', 1).'?action=install&module='.urlencode($name).'&repository='.((int) $a['repository']).'&token='.newToken().'">'.$langs->trans('MMIDoliModsInstall').'</a>';
		}
		print '<a class="butActionDelete small" href="'.$_SERVER['PHP_SELF'].'?action=disableorphan&module='.urlencode($name).'&token='.newToken().'">'.$langs->trans('MMIDoliModsDisableOrphan').'</a>';
		print '</td></tr>';
	}
	print '</table></div>';
}

// what the repositories offer and is not installed: in the search tab
if (!empty($overview['available'])) {
	print '<br><div class="opacitymedium">'.$langs->trans('MMIDoliModsSeeSearch', count($overview['available']), dol_buildpath('/mmidolimods/search.php', 1)).'</div>';
}

print dol_get_fiche_end();
llxFooter();
$db->close();
