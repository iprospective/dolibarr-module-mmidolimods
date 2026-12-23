<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    search.php
 * \ingroup mmidolimods
 * \brief   Search the modules of the repositories on several criteria (words, domain, editor, repository,
 *          compatibility, stable versions), and install one with the modules it depends on — the plan is
 *          shown before anything is done; enabling it afterwards enables its dependencies too.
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
$repoId = (int) GETPOST('repository', 'int');
$submitted = '' !== GETPOST('q', 'alphanohtml') || GETPOSTISSET('sort');
// an empty choice of a Dolibarr select is « -1 »: no filter
$none = function ($v) {
	return in_array((string) $v, array('', '-1', '0'), true) ? '' : (string) $v;
};
$criteria = array(
	'q' => trim(GETPOST('q', 'alphanohtml')),
	'repository' => max(0, (int) GETPOST('repo', 'int')),
	'domain' => $none(GETPOST('domain', 'aZ09')),
	'editor' => $none(trim(GETPOST('editor', 'alphanohtml'))),
	// shown compatible ones only, unless the visitor unticks it
	'compatible' => $submitted ? (int) GETPOST('compatible', 'int') : 1,
	'stable' => (int) GETPOST('stable', 'int'),
	'license' => in_array(GETPOST('license', 'aZ09'), array('free', 'unknown'), true) ? GETPOST('license', 'aZ09') : '',
	'quality' => in_array((int) GETPOST('quality', 'int'), array(40, 60, 80), true) ? (int) GETPOST('quality', 'int') : 0,
	'sort' => in_array(GETPOST('sort', 'aZ09'), array('relevance', 'name', 'editor', 'stars', 'quality'), true) ? GETPOST('sort', 'aZ09') : 'relevance',
);
// modules per page: chosen on the page, kept in the setup of the module
$perPageChoices = array(10, 25, 50, 100, 200);
if (GETPOSTISSET('limit') && in_array((int) GETPOST('limit', 'int'), $perPageChoices, true) && (int) GETPOST('limit', 'int') !== getDolGlobalInt('MMIDOLIMODS_SEARCH_PER_PAGE', 25)) {
	require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
	dolibarr_set_const($db, 'MMIDOLIMODS_SEARCH_PER_PAGE', (string) (int) GETPOST('limit', 'int'), 'chaine', 0, '', $conf->entity);
}
$perPage = in_array(getDolGlobalInt('MMIDOLIMODS_SEARCH_PER_PAGE', 25), $perPageChoices, true) ? getDolGlobalInt('MMIDOLIMODS_SEARCH_PER_PAGE', 25) : 25;
$inventory = new DoliModsInventory($db);
$repositories = DoliModsRepository::fetchAll($db, true);
list($indexes, $errors) = $inventory->indexes($repositories, 'refresh' === $action);
$installedInfo = $inventory->installed();
$installed = array_fill_keys(array_keys($installedInfo), true);
$core = DoliModsInventory::coreModules();
$isCore = function ($n) use ($core) {
	return isset($core[$n]);
};
$query = http_build_query(array_filter($criteria + array('p' => GETPOST('p', 'int')), function ($v) {
	return '' !== $v && 0 !== $v && null !== $v;
}));

// install a module and what it depends on
if ('confirm_install' === $action && GETPOST('confirm', 'alpha') === 'yes') {
	$plan = DoliModsLogic::plan($module, $repoId, $indexes, $installed, $isCore, DOL_VERSION, PHP_VERSION);
	$installer = new DoliModsInstaller($db);
	if (empty($plan['install']) || !empty($plan['missing']) || !empty($plan['incompatible'])) {
		setEventMessages($langs->trans('MMIDoliModsPlanImpossible', $module), array_map('dol_escape_htmltag', array_merge($plan['missing'], $plan['incompatible'])), 'errors');
	} else {
		$activate = in_array(GETPOST('activate', 'alpha'), array('on', '1', 'true'), true) ? $module : null;
		$r = $installer->installPlan($plan, $repositories, $activate);
		if ($r['ok']) {
			setEventMessages($langs->trans($r['activated'] ? 'MMIDoliModsPlanDoneActivated' : 'MMIDoliModsPlanDone', implode(', ', $r['installed'])), array_map('dol_escape_htmltag', $installer->log), 'mesgs');
		} else {
			setEventMessages($langs->trans('MMIDoliModsPlanFailed', (string) ($r['failed'] ?: $module)).' : '.$langs->trans($installer->error), array_map('dol_escape_htmltag', $installer->log), 'errors');
			if (!empty($r['installed'])) {
				setEventMessages($langs->trans('MMIDoliModsPlanPartly', implode(', ', $r['installed'])), null, 'warnings');
			}
		}
	}
	header('Location: '.$_SERVER['PHP_SELF'].'?'.$query.'#mod-'.$module);
	exit;
}

$form = new Form($db);
llxHeader('', $langs->trans('MMIDoliModsTabSearch'), '', '', 0, 0, '', '', '', 'mod-mmidolimods page-search');
print load_fiche_titre($langs->trans('MMIDoliModsMenu'), '', 'technic');
print dol_get_fiche_head(mmidolimods_prepare_head(), 'search', '', -1, 'technic');

// the plan, shown before anything is done
if ('install' === $action) {
	$plan = DoliModsLogic::plan($module, $repoId, $indexes, $installed, $isCore, DOL_VERSION, PHP_VERSION);
	$text = '<b>'.$langs->trans('MMIDoliModsPlanWillInstall').'</b><ul>';
	foreach ($plan['install'] as $step) {
		$t = $step['target'];
		$compat = DoliModsLogic::compatLabel($t, $step['module']);
		$text .= '<li>'.dol_escape_htmltag($step['module']['label']).' <span class="opacitymedium">('.dol_escape_htmltag($step['name']).', '.dol_escape_htmltag((string) (null !== $t['version'] && '' !== $t['version'] ? $t['version'] : $t['ref'])).('' !== $compat ? ', '.$langs->trans('MMIDoliModsCompat', $compat) : '').', '.dol_escape_htmltag($repositories[$step['repository']]->label).')</span>'.($step['name'] !== $module ? ' — '.$langs->trans('MMIDoliModsPlanDependency') : '').'</li>';
	}
	$text .= '</ul>';
	if (!empty($plan['core'])) {
		$text .= $langs->trans('MMIDoliModsPlanCore', dol_escape_htmltag(implode(', ', $plan['core']))).'<br>';
	}
	if (!empty($plan['missing'])) {
		$text .= '<span class="error">'.$langs->trans('MMIDoliModsPlanMissing', dol_escape_htmltag(implode(', ', $plan['missing']))).'</span><br>';
	}
	if (!empty($plan['incompatible'])) {
		$text .= '<span class="error">'.$langs->trans('MMIDoliModsPlanIncompatible', DOL_VERSION, implode(', ', $plan['incompatible'])).'</span><br>';
	}
	if (!empty($plan['conflicts'])) {
		$text .= '<span class="warning">'.$langs->trans('MMIDoliModsPlanConflicts', dol_escape_htmltag(implode(', ', $plan['conflicts']))).'</span><br>';
	}
	$questions = array(array('type' => 'checkbox', 'name' => 'activate', 'label' => $langs->trans('MMIDoliModsPlanActivate'), 'value' => 0));
	if (empty($plan['missing']) && empty($plan['incompatible']) && !empty($plan['install'])) {
		print $form->formconfirm($_SERVER['PHP_SELF'].'?module='.urlencode($module).'&repository='.$repoId.'&'.$query, $langs->trans('MMIDoliModsInstall').' '.dol_escape_htmltag($module), $text, 'confirm_install', $questions, 0, 1, 'auto', 'auto');
	} else {
		print info_admin($text, 0, 0, 'error');
	}
}
foreach ($errors as $id => $err) {
	print info_admin($langs->trans('MMIDoliModsIndexError', dol_escape_htmltag($repositories[$id]->label.' — '.$err)), 0, 0, 'warning');
}
if (empty($repositories)) {
	print info_admin($langs->trans('MMIDoliModsNoRepositoryYet', dol_buildpath('/mmidolimods/admin/setup.php', 1)));
}

// the criteria
$domains = array();
$editors = array();
foreach ($indexes as $index) {
	foreach ($index['modules'] as $m) {
		foreach ($m['domains'] as $d) {
			$domains[$d['code']] = $d['label'];
		}
		if ('' !== trim($m['editor'])) {
			$editors[trim($m['editor'])] = trim($m['editor']);
		}
	}
}
asort($domains);
uksort($editors, function ($a, $b) {
	return strcmp(DoliModsLogic::fold($a), DoliModsLogic::fold($b));
});
$repoChoices = array();
foreach ($indexes as $id => $index) {
	$repoChoices[$id] = $repositories[$id]->label;
}
print '<form method="GET" action="'.$_SERVER['PHP_SELF'].'" class="marginbottomonly">';
print '<div class="inline-block marginrightonly"><input type="search" name="q" class="minwidth300" value="'.dol_escape_htmltag($criteria['q']).'" placeholder="'.dol_escape_htmltag($langs->trans('MMIDoliModsSearchPlaceholder')).'" autofocus></div>';
print '<div class="inline-block marginrightonly">'.$form->selectarray('domain', $domains, $criteria['domain'], $langs->trans('MMIDoliModsAnyDomain'), 0, 0, '', 0, 0, 0, '', 'minwidth150', 1).'</div>';
print '<div class="inline-block marginrightonly">'.$form->selectarray('editor', $editors, $criteria['editor'], $langs->trans('MMIDoliModsAnyEditor'), 0, 0, '', 0, 0, 0, '', 'minwidth150', 1).'</div>';
if (count($repoChoices) > 1) {
	print '<div class="inline-block marginrightonly">'.$form->selectarray('repo', $repoChoices, $criteria['repository'], $langs->trans('MMIDoliModsAnyRepository'), 0, 0, '', 0, 0, 0, '', 'minwidth150', 1).'</div>';
}
print '<div class="inline-block marginrightonly"><label><input type="checkbox" name="compatible" value="1"'.($criteria['compatible'] ? ' checked' : '').'> '.$langs->trans('MMIDoliModsOnlyCompatible', DOL_VERSION).'</label></div>';
print '<div class="inline-block marginrightonly"><label><input type="checkbox" name="stable" value="1"'.($criteria['stable'] ? ' checked' : '').'> '.$langs->trans('MMIDoliModsOnlyStable').'</label></div>';
print '<div class="inline-block marginrightonly">'.$form->selectarray('license', array('free' => $langs->trans('MMIDoliModsLicenseFree'), 'unknown' => $langs->trans('MMIDoliModsLicenseUnknown')), $criteria['license'], $langs->trans('MMIDoliModsAnyLicense'), 0, 0, '', 0, 0, 0, '', 'minwidth100', 1).'</div>';
print '<div class="inline-block marginrightonly">'.$form->selectarray('quality', array(40 => $langs->trans('MMIDoliModsQualityMin', 40), 60 => $langs->trans('MMIDoliModsQualityMin', 60), 80 => $langs->trans('MMIDoliModsQualityMin', 80)), $criteria['quality'], $langs->trans('MMIDoliModsAnyQuality'), 0, 0, '', 0, 0, 0, '', 'minwidth100', 1).'</div>';
print '<div class="inline-block marginrightonly">'.$form->selectarray('sort', array('relevance' => $langs->trans('MMIDoliModsSortRelevance'), 'name' => $langs->trans('MMIDoliModsSortName'), 'editor' => $langs->trans('MMIDoliModsSortEditor'), 'stars' => $langs->trans('MMIDoliModsSortStars'), 'quality' => $langs->trans('MMIDoliModsSortQuality')), $criteria['sort'], 0, 0, 0, '', 0, 0, 0, '', 'minwidth100', 1).'</div>';
print '<div class="inline-block marginrightonly">'.$form->selectarray('limit', array_combine($perPageChoices, array_map(function ($n) use ($langs) {
	return $langs->trans('MMIDoliModsPerPage', $n);
}, $perPageChoices)), $perPage, 0, 0, 0, '', 0, 0, 0, '', 'minwidth100', 1).'</div>';
print '<input type="submit" class="button small" value="'.$langs->trans('Search').'"> <a href="'.$_SERVER['PHP_SELF'].'">'.$langs->trans('RemoveFilter').'</a>';
print ' · <a href="'.$_SERVER['PHP_SELF'].'?action=refresh&'.$query.'&token='.newToken().'">'.$langs->trans('MMIDoliModsRefresh').'</a>';
print '</form>';

// the results
$found = DoliModsLogic::search($indexes, $criteria, DOL_VERSION, PHP_VERSION);
$pages = max(1, (int) ceil(count($found) / $perPage));
$page = min($pages, max(1, (int) GETPOST('p', 'int')));
$pageLink = function ($p) use ($criteria) {
	return $_SERVER['PHP_SELF'].'?'.http_build_query(array_filter($criteria + array('p' => $p))).'&sort='.urlencode($criteria['sort']);
};
$pager = '<div class="inline-block opacitymedium">'.$langs->trans('MMIDoliModsResults', count($found)).'</div>';
if ($pages > 1) {
	$pager .= '<div class="inline-block floatright">'.($page > 1 ? '<a href="'.$pageLink($page - 1).'">‹</a> ' : '').$langs->trans('Page').' '.$page.' / '.$pages.($page < $pages ? ' <a href="'.$pageLink($page + 1).'">›</a>' : '').'</div>';
}
print '<div>'.$pager.'</div>';
print '<div class="div-table-responsive"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th>'.$langs->trans('Module').'</th><th>'.$langs->trans('MMIDoliModsEditor').'</th><th>'.$langs->trans('MMIDoliModsDomains').'</th><th>'.$langs->trans('Description').'</th><th>'.$langs->trans('MMIDoliModsPopularity').'</th><th>'.$langs->trans('MMIDoliModsDependencies').'</th><th>'.$langs->trans('MMIDoliModsAvailable').'</th><th></th></tr>';
foreach (array_slice($found, ($page - 1) * $perPage, $perPage) as $r) {
	$m = $r['module'];
	$t = $r['target'];
	print '<tr class="oddeven" id="mod-'.dol_escape_htmltag($m['name']).'"><td class="tdtop"><span class="bold">'.dol_escape_htmltag($m['label']).'</span><br><span class="opacitymedium small">'.dol_escape_htmltag($m['name']).($m['numero'] ? ' · n° '.((int) $m['numero']) : '').'</span>';
	print '<br><span class="small '.('' === $m['license'] ? 'opacitymedium' : '').'">'.('' !== $m['license'] ? dol_escape_htmltag($m['license']) : $langs->trans('MMIDoliModsLicenseUnknown')).'</span>';
	print ('' !== $m['homepage'] ? '<br><a class="small" href="'.dol_escape_htmltag($m['homepage']).'" target="_blank" rel="noopener noreferrer">'.$langs->trans('MMIDoliModsDetails').'</a>' : '').'</td>';
	print '<td class="tdtop small">'.('' !== $m['editor'] ? '<a href="'.$_SERVER['PHP_SELF'].'?'.http_build_query(array_filter(array('editor' => $m['editor'], 'compatible' => $criteria['compatible'], 'sort' => $criteria['sort']))).'">'.dol_escape_htmltag($m['editor']).'</a>' : '<span class="opacitymedium">—</span>').'</td>';
	print '<td class="tdtop small">';
	foreach ($m['domains'] as $d) {
		print '<a class="badge badge-info marginrightonly" href="'.$_SERVER['PHP_SELF'].'?'.http_build_query(array_filter(array('domain' => $d['code'], 'compatible' => $criteria['compatible'], 'sort' => $criteria['sort']))).'">'.dol_escape_htmltag($d['label']).'</a>';
	}
	print empty($m['domains']) ? '<span class="opacitymedium">—</span>' : '';
	print '</td>';
	print '<td class="small tdtop">'.dol_escape_htmltag(dol_trunc($m['description'], 260));
	if (!empty($m['features'])) {
		print '<div class="paddingtop">';
		foreach (array_slice($m['features'], 0, 8) as $f) {
			print '<span class="badge badge-secondary marginrightonly" title="'.dol_escape_htmltag((string) $f['en']).'">'.dol_escape_htmltag($f['label']).'</span>';
		}
		print count($m['features']) > 8 ? '<span class="opacitymedium">+'.(count($m['features']) - 8).'</span>' : '';
		print '</div>';
	}
	print '</td>';
	// popularity and quality, as given by the catalogue
	print '<td class="tdtop small nowrap">';
	if (null !== $m['quality']) {
		$qc = $m['quality'] >= 70 ? 'badge-status4' : ($m['quality'] >= 40 ? 'badge-status1' : 'badge-status8');
		$qb = '<span class="badge '.$qc.'" title="'.dol_escape_htmltag($langs->transnoentitiesnoconv('MMIDoliModsQualityHelp')).'">'.$langs->trans('MMIDoliModsQuality').' '.((int) $m['quality']).'/100</span>';
		print '' !== $m['homepage'] ? '<a href="'.dol_escape_htmltag($m['homepage']).'" target="_blank" rel="noopener noreferrer">'.$qb.'</a>' : $qb;
		print '<br>';
	}
	if ($m['stars'] > 0) {
		print '<span title="'.dol_escape_htmltag($langs->transnoentitiesnoconv('MMIDoliModsStarsHelp')).'">★ '.((int) $m['stars']).'</span>';
		print $m['forks'] > 0 ? ' <span class="opacitymedium" title="forks">⑂ '.((int) $m['forks']).'</span>' : '';
		print '<br>';
	}
	if (null !== $m['rating']) {
		print '<span class="opacitymedium" title="'.dol_escape_htmltag($langs->transnoentitiesnoconv('MMIDoliModsRatingHelp')).'">'.$langs->trans('MMIDoliModsRating', number_format($m['rating']['average'], 1, ',', ''), (int) $m['rating']['count']).'</span>';
	}
	print null === $m['quality'] && 0 === $m['stars'] && null === $m['rating'] ? '<span class="opacitymedium">—</span>' : '';
	print '</td>';
	// what it needs: modules of the core, modules to install (already there or not)
	$deps = array();
	foreach ($m['depends'] as $d) {
		$there = isset($installed[$d['name']]);
		$deps[] = '<span class="badge '.($d['core'] || $isCore($d['name']) ? 'badge-secondary' : ($there ? 'badge-status4' : 'badge-status1')).'" title="'.dol_escape_htmltag($langs->trans($d['core'] || $isCore($d['name']) ? 'MMIDoliModsDepCore' : ($there ? 'MMIDoliModsDepThere' : 'MMIDoliModsDepToInstall'))).'">'.dol_escape_htmltag($d['name']).'</span>';
	}
	print '<td class="tdtop small">'.(empty($deps) ? '<span class="opacitymedium">—</span>' : implode(' ', $deps)).'</td>';
	$compat = DoliModsLogic::compatLabel($t, $m);
	print '<td class="tdtop">'.(null !== $t ? dol_escape_htmltag((string) (null !== $t['version'] && '' !== $t['version'] ? $t['version'] : $t['ref'])).('channel' === $t['kind'] ? ' <span class="opacitymedium small">(dev)</span>' : '') : '<span class="opacitymedium">'.$langs->trans('MMIDoliModsNoCompatibleVersion').'</span>')
		.('' !== $compat ? '<br><span class="small '.(null !== $t && !$t['compatible'] ? 'error' : 'opacitymedium').'">'.$langs->trans('MMIDoliModsCompat', $compat).'</span>' : '').'</td>';
	if (isset($installed[$m['name']])) {
		$inst = $installedInfo[$m['name']];
		print '<td class="right tdtop"><a href="'.dol_buildpath('/mmidolimods/modules.php', 1).'#mod-'.urlencode($m['name']).'">'.$langs->trans('MMIDoliModsAlreadyInstalled').'</a>'
			.($inst['enabled'] && null !== $inst['setup_url'] ? ' <a href="'.dol_escape_htmltag($inst['setup_url']).'" title="'.$langs->trans('Setup').'">'.img_picto($langs->trans('Setup'), 'setup').'</a>' : '').'</td>';
	} elseif (null !== $t && !$t['compatible']) {
		print '<td class="right tdtop"><span class="badge badge-status8" title="'.dol_escape_htmltag($langs->trans('MMIDoliModsNotCompatible')).'">'.$langs->trans('MMIDoliModsIncompatible').'</span></td>';
	} else {
		print '<td class="right tdtop nowraponall">'.(null !== $t ? '<a class="butAction small" href="'.$_SERVER['PHP_SELF'].'?action=install&module='.urlencode($m['name']).'&repository='.((int) $r['repository']).'&'.$query.'&token='.newToken().'">'.$langs->trans('MMIDoliModsInstall').'</a>' : '').'</td>';
	}
	print '</tr>';
}
if (empty($found)) {
	print '<tr class="oddeven"><td colspan="8"><span class="opacitymedium">'.$langs->trans('MMIDoliModsNothingFound').'</span></td></tr>';
}
print '</table></div>';
print '<div>'.$pager.'</div>';

print dol_get_fiche_end();
llxFooter();
$db->close();
