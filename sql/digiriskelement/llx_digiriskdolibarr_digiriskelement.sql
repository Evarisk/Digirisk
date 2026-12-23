-- Copyright (C) 2021-2023 EVARISK <technique@evarisk.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program.  If not, see https://www.gnu.org/licenses/.

CREATE TABLE llx_digiriskdolibarr_digiriskelement(
	rowid            integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	ref              varchar(128) DEFAULT '(PROV)' NOT NULL,
	ref_ext          varchar(128),
	entity           integer DEFAULT 1 NOT NULL,
	date_creation    datetime NOT NULL,
	tms              timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	import_key       varchar(14),
	status           smallint DEFAULT 1,
	label            varchar(255) NOT NULL,
	description      text,
	element_type     varchar(50),
  photo            varchar(255),
  show_in_selector boolean DEFAULT TRUE NOT NULL,
  people_percentage double(24,8),
  date_review      datetime,
  fk_user_review   integer,
  fk_user_creat    integer NOT NULL,
	fk_user_modif    integer,
	fk_parent        integer DEFAULT 0 NOT NULL,
  fk_standard      integer DEFAULT 1 NOT NULL,
  `ranks`          integer
) ENGINE=innodb;
