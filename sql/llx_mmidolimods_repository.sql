-- Copyright (C) 2026 Mathieu Moulin <mathieu@iprospective.fr>
-- GPL v3 or later. Repositories of modules read by MMI DoliMods.

CREATE TABLE llx_mmidolimods_repository (
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	label varchar(128) NOT NULL,
	url varchar(512) NOT NULL,
	apikey varchar(512),
	active smallint DEFAULT 1 NOT NULL,
	position integer DEFAULT 0 NOT NULL,
	last_fetch datetime,
	last_status varchar(16),
	last_error varchar(512),
	nb_modules integer,
	datec datetime,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
