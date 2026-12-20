<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file    lib/mmidolimods.lib.php
 * \ingroup mmidolimods
 * \brief   Tabs of the pages of MMI DoliMods.
 */

/**
 * @return array tabs: the modules, the repositories
 */
function mmidolimods_prepare_head()
{
	global $langs;
	$langs->load('mmidolimods@mmidolimods');
	$h = 0;
	$head = array();
	$head[$h][0] = dol_buildpath('/mmidolimods/modules.php', 1);
	$head[$h][1] = $langs->trans('MMIDoliModsTabModules');
	$head[$h][2] = 'modules';
	$h++;
	$head[$h][0] = dol_buildpath('/mmidolimods/search.php', 1);
	$head[$h][1] = $langs->trans('MMIDoliModsTabSearch');
	$head[$h][2] = 'search';
	$h++;
	$head[$h][0] = dol_buildpath('/mmidolimods/admin/setup.php', 1);
	$head[$h][1] = $langs->trans('MMIDoliModsTabRepositories');
	$head[$h][2] = 'repositories';
	$h++;

	return $head;
}
