<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    admin/setup.php
 * \ingroup mmidolimods
 * \brief   The repositories of modules: URL of the index, key, order; how long an index is cached.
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
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once __DIR__.'/../lib/mmidolimods.lib.php';
require_once __DIR__.'/../class/dolimodsrepository.class.php';

/** @var Conf $conf */
/** @var DoliDB $db */
/** @var Translate $langs */
/** @var User $user */

$langs->loadLangs(array('admin', 'mmidolimods@mmidolimods'));
if (!$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$id = ((int) GETPOST('id', 'int'));

if ('save' === $action) {
	$repo = new DoliModsRepository($db);
	if ($id > 0 && $repo->fetch($id) <= 0) {
		accessforbidden();
	}
	$repo->label = GETPOST('label', 'alphanohtml');
	$repo->url = GETPOST('url', 'alphanohtml');
	$key = GETPOST('apikey', 'none');
	if ('' !== $key || GETPOST('clearkey', 'int')) {
		$repo->apikey = GETPOST('clearkey', 'int') ? '' : trim($key); // an empty field keeps the key known
	}
	$repo->active = GETPOST('active', 'int') ? 1 : 0;
	$repo->position = ((int) GETPOST('position', 'int'));
	if ($repo->save() > 0) {
		setEventMessages($langs->trans('MMIDoliModsRepositorySaved'), null);
		header('Location: '.$_SERVER['PHP_SELF']);
		exit;
	}
	setEventMessages($langs->trans($repo->error), null, 'errors');
	$action = $id > 0 ? 'edit' : 'create';
} elseif ('confirm_delete' === $action && GETPOST('confirm', 'alpha') === 'yes') {
	$repo = new DoliModsRepository($db);
	if ($repo->fetch($id) > 0 && $repo->delete() > 0) {
		setEventMessages($langs->trans('MMIDoliModsRepositoryDeleted'), null);
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
} elseif ('test' === $action) {
	$repo = new DoliModsRepository($db);
	if ($repo->fetch($id) > 0) {
		$index = $repo->index(true);
		if (null === $index) {
			setEventMessages($langs->trans('MMIDoliModsIndexError', $repo->error), null, 'errors');
		} else {
			setEventMessages($langs->trans('MMIDoliModsIndexOk', count($index['modules'])), null);
		}
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
} elseif ('setcache' === $action) {
	dolibarr_set_const($db, 'MMIDOLIMODS_CACHE_HOURS', (string) max(0, ((int) GETPOST('MMIDOLIMODS_CACHE_HOURS', 'int'))), 'chaine', 0, '', $conf->entity);
	setEventMessages($langs->trans('SetupSaved'), null);
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

$form = new Form($db);
llxHeader('', $langs->trans('MMIDoliModsSetup'), '', '', 0, 0, '', '', '', 'mod-mmidolimods page-admin-setup');
$linkback = '<a href="'.DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1">'.$langs->trans('BackToModuleList').'</a>';
print load_fiche_titre($langs->trans('MMIDoliModsSetup'), $linkback, 'title_setup');
print dol_get_fiche_head(mmidolimods_prepare_head(), 'repositories', '', -1, 'technic');

if ('delete' === $action) {
	print $form->formconfirm($_SERVER['PHP_SELF'].'?id='.$id, $langs->trans('MMIDoliModsDeleteRepository'), $langs->trans('MMIDoliModsConfirmDeleteRepository'), 'confirm_delete', '', 0, 1);
}

print '<span class="opacitymedium">'.$langs->trans('MMIDoliModsRepositoriesHelp').'</span><br><br>';

$repos = DoliModsRepository::fetchAll($db);
print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
print '<tr class="liste_titre"><th>'.$langs->trans('Label').'</th><th>'.$langs->trans('URL').'</th><th>'.$langs->trans('MMIDoliModsKey').'</th><th class="center">'.$langs->trans('Status').'</th><th>'.$langs->trans('MMIDoliModsLastRead').'</th><th class="right">'.$langs->trans('MMIDoliModsModules').'</th><th></th></tr>';
foreach ($repos as $r) {
	print '<tr class="oddeven"><td>'.dol_escape_htmltag($r->label).'</td><td class="tdoverflowmax300" title="'.dol_escape_htmltag($r->url).'">'.dol_escape_htmltag($r->url).'</td>';
	print '<td>'.('' !== $r->apikey ? $langs->trans('MMIDoliModsKeySet') : '<span class="opacitymedium">'.$langs->trans('None').'</span>').'</td>';
	print '<td class="center">'.($r->active ? img_picto($langs->trans('Enabled'), 'switch_on') : img_picto($langs->trans('Disabled'), 'switch_off')).'</td>';
	print '<td>'.($r->last_fetch ? dol_print_date($r->last_fetch, 'dayhour').' — '.('ok' === $r->last_status ? $langs->trans('MMIDoliModsReadOk') : '<span class="error" title="'.dol_escape_htmltag((string) $r->last_error).'">'.$langs->trans('Error').'</span>') : '<span class="opacitymedium">'.$langs->trans('MMIDoliModsNeverRead').'</span>').'</td>';
	print '<td class="right">'.(null === $r->nb_modules ? '' : (int) $r->nb_modules).'</td>';
	print '<td class="right nowraponall"><a class="reposition" href="'.$_SERVER['PHP_SELF'].'?action=test&id='.$r->id.'&token='.newToken().'">'.$langs->trans('MMIDoliModsReadNow').'</a> · '
		.'<a href="'.$_SERVER['PHP_SELF'].'?action=edit&id='.$r->id.'">'.img_edit().'</a> '
		.'<a href="'.$_SERVER['PHP_SELF'].'?action=delete&id='.$r->id.'&token='.newToken().'">'.img_delete().'</a></td></tr>';
}
if (empty($repos)) {
	print '<tr class="oddeven"><td colspan="7"><span class="opacitymedium">'.$langs->trans('MMIDoliModsNoRepository').'</span></td></tr>';
}
print '</table></div>';

// form: create or edit
$edit = new DoliModsRepository($db);
if ('edit' === $action && $id > 0) {
	$edit->fetch($id);
}
if ('save' === GETPOST('action', 'aZ09')) {
	$edit->label = GETPOST('label', 'alphanohtml');
	$edit->url = GETPOST('url', 'alphanohtml');
}
print '<br>'.load_fiche_titre($langs->trans($edit->id ? 'MMIDoliModsEditRepository' : 'MMIDoliModsAddRepository'), '', '');
print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="save">';
if ($edit->id) {
	print '<input type="hidden" name="id" value="'.((int) $edit->id).'">';
}
print '<table class="noborder centpercent">';
print '<tr class="oddeven"><td class="titlefieldcreate fieldrequired">'.$langs->trans('Label').'</td><td><input name="label" class="minwidth300" value="'.dol_escape_htmltag($edit->label).'"></td></tr>';
print '<tr class="oddeven"><td class="fieldrequired">'.$langs->trans('MMIDoliModsIndexUrl').'</td><td><input name="url" class="minwidth500" placeholder="https://dolimods.org/repo/index.json" value="'.dol_escape_htmltag($edit->url).'"></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('MMIDoliModsKey').'</td><td><input name="apikey" type="password" autocomplete="new-password" class="minwidth300" value="" placeholder="'.dol_escape_htmltag($langs->trans($edit->apikey ? 'MMIDoliModsKeyKeep' : 'MMIDoliModsKeyOptional')).'">';
if ($edit->apikey) {
	print ' <label><input type="checkbox" name="clearkey" value="1"> '.$langs->trans('MMIDoliModsKeyRemove').'</label>';
}
print '</td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('Position').'</td><td><input name="position" type="number" class="width75" value="'.((int) $edit->position).'"></td></tr>';
print '<tr class="oddeven"><td>'.$langs->trans('Active').'</td><td><input type="checkbox" name="active" value="1"'.($edit->active ? ' checked' : '').'></td></tr>';
print '</table><div class="center"><input type="submit" class="button button-save" value="'.$langs->trans('Save').'">';
if ($edit->id) {
	print ' <a class="button button-cancel" href="'.$_SERVER['PHP_SELF'].'">'.$langs->trans('Cancel').'</a>';
}
print '</div></form>';

// cache
print '<br>'.load_fiche_titre($langs->trans('Parameters'), '', '');
print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'"><input type="hidden" name="token" value="'.newToken().'"><input type="hidden" name="action" value="setcache">';
print '<table class="noborder centpercent"><tr class="oddeven"><td class="titlefieldcreate">'.$langs->trans('MMIDoliModsCacheHours').'</td><td><input name="MMIDOLIMODS_CACHE_HOURS" type="number" min="0" class="width75" value="'.((int) getDolGlobalString('MMIDOLIMODS_CACHE_HOURS', '6')).'"> <input type="submit" class="button small" value="'.$langs->trans('Save').'"></td></tr></table></form>';

print dol_get_fiche_end();
llxFooter();
$db->close();
