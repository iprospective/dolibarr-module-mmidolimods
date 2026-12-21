<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    js/admintab.js.php
 * \ingroup mmidolimods
 * \brief   Adds a « DoliMods » tab to the page of the modules of Dolibarr (admin/modules.php), for the
 *          administrators: the core gives no hook for its tabs, so the tab is copied from one of its own.
 */
if (!defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}
if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', 1);
}
if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1);
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', 1);
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', 1);
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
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

/** @var Translate $langs */
/** @var User $user */

header('Content-Type: application/javascript; charset=UTF-8');
header('Cache-Control: private, max-age=3600');
if (empty($user->admin)) {
	exit; // the tab is for the administrators only
}
$langs->load('mmidolimods@mmidolimods');
$url = dol_buildpath('/mmidolimods/search.php', 1);
?>
(function () {
	'use strict';
	function addTab() {
		if (!/\/admin\/modules\.php$/.test(window.location.pathname) || document.getElementById('mmidolimods-tab')) {
			return;
		}
		var bar = document.querySelector('div.tabs');
		var model = bar ? bar.querySelector('.tabsElem:not(.tabsElemActive)') : null;
		if (!model) {
			return;
		}
		var tab = model.cloneNode(true);
		tab.className = 'inline-block tabsElem';
		var inner = tab.querySelector('.tab');
		if (inner) {
			inner.className = 'tab tabunactive';
		}
		var a = tab.querySelector('a');
		if (!a) {
			return;
		}
		a.id = 'mmidolimods-tab';
		a.href = <?php echo json_encode($url); ?>;
		a.title = <?php echo json_encode($langs->transnoentitiesnoconv('MMIDoliModsAdminTabHelp')); ?>;
		a.textContent = <?php echo json_encode($langs->transnoentitiesnoconv('MMIDoliModsAdminTab')); ?>;
		bar.appendChild(tab);
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', addTab);
	} else {
		addTab();
	}
})();
