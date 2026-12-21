<?php
/* Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \defgroup   mmidolimods     Module MMI DoliMods
 * \brief      Installs and updates Dolibarr modules from repositories (dolimods.org, private ones).
 * \file       core/modules/modMMIDoliMods.class.php
 * \ingroup    mmidolimods
 */
include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Descriptor of the module MMI DoliMods.
 */
class modMMIDoliMods extends DolibarrModules
{
	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		global $conf;

		$this->db = $db;
		$this->numero = 437832;
		$this->rights_class = 'mmidolimods';
		$this->family = "technic";
		$this->module_position = '91';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = "ModuleMMIDoliModsDesc";
		$this->descriptionlong = "ModuleMMIDoliModsDescLong";
		$this->editor_name = 'Mathieu Moulin iProspective (MMI)';
		$this->editor_url = 'https://iprospective.fr';
		$this->version = '0.2.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'technic';
		// the « DoliMods » tab of the page of the modules (admin/modules.php)
		$this->module_parts = array('js' => array('/mmidolimods/js/admintab.js.php'));
		$this->dirs = array('/mmidolimods/cache', '/mmidolimods/backup', '/mmidolimods/temp');
		$this->config_page_url = array("setup.php@mmidolimods");
		$this->depends = array();
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->langfiles = array("mmidolimods@mmidolimods");
		$this->phpmin = array(7, 4);
		$this->need_dolibarr_version = array(16, 0);

		$this->const = array(
			0 => array('MMIDOLIMODS_CACHE_HOURS', 'chaine', '6', 'Hours an index is kept in cache', 0, 'current', 0),
		);

		$this->tabs = array();
		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();
		$this->rights = array();

		$this->menu = array();
		$r = 0;
		$this->menu[$r++] = array(
			'fk_menu' => 'fk_mainmenu=home,fk_leftmenu=setup',
			'type' => 'left',
			'titre' => 'MMIDoliModsMenu',
			'mainmenu' => 'home',
			'leftmenu' => 'mmidolimods',
			'url' => '/mmidolimods/modules.php',
			'langs' => 'mmidolimods@mmidolimods',
			'position' => 1910,
			'enabled' => 'isModEnabled("mmidolimods")',
			'perms' => '$user->admin',
			'target' => '',
			'user' => 0,
		);
	}

	/**
	 * Function called when module is enabled.
	 *
	 * @param string $options Options when enabling module ('', 'noboxes')
	 * @return int 1 if OK, 0 if KO
	 */
	public function init($options = '')
	{
		$result = $this->_load_tables('/mmidolimods/sql/');
		if ($result < 0) {
			return -1;
		}
		global $conf;
		// the one repository given at first: the index of dolimods.org (only when none is declared yet)
		$res = $this->db->query("SELECT COUNT(*) AS nb FROM ".MAIN_DB_PREFIX."mmidolimods_repository WHERE entity = ".((int) $conf->entity));
		$obj = $res ? $this->db->fetch_object($res) : null;
		if ($obj && 0 === (int) $obj->nb) {
			$this->db->query("INSERT INTO ".MAIN_DB_PREFIX."mmidolimods_repository (entity, label, url, active, position, datec)"
				." VALUES (".((int) $conf->entity).", 'dolimods.org', 'https://dolimods.org/repo/index.json', 1, 0, '".$this->db->idate(dol_now())."')");
		}
		$sql = array();

		return $this->_init($sql, $options);
	}

	/**
	 * Function called when module is disabled.
	 *
	 * @param string $options Options when disabling module ('', 'noboxes')
	 * @return int 1 if OK, 0 if KO
	 */
	public function remove($options = '')
	{
		$sql = array();

		return $this->_remove($sql, $options);
	}
}
