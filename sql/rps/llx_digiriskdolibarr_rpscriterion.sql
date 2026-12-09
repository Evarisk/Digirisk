-- Copyright (C) 2026 EVARISK <technique@evarisk.com>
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

-- Questions complementaires de l'entite (#5877), posees apres les 26 criteres de la grille RPS-DU de l'INRS :
-- dans la fenetre d'evaluation d'une unite et dans les questionnaires des salaries. Chacune est rattachee a un
-- facteur (sub_category, 0 a 5) et compte dans sa cotation comme un critere de la grille.
-- Ses reponses portent le numero 1000 + rowid (llx_digiriskdolibarr_rpsanswer.criterion, cle des reponses JSON des
-- questionnaires), hors des 26 criteres de la grille et de la plage 900 de "Faire le point".
-- reversed : 1 pour une ressource (Jamais est la reponse la plus grave). active : 0 = plus posee, ses reponses restent.
-- inrs_position : renseigne, la ligne reformule le critere de ce numero de la grille INRS (1 a 26) au lieu d'en ajouter un :
-- question (evaluation en groupe) et question_self (questionnaire du salarie) remplacent ses deux formulations ; son
-- facteur, son sens et son numero ne changent pas.
CREATE TABLE llx_digiriskdolibarr_rpscriterion(
  rowid          integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity         integer DEFAULT 1 NOT NULL,
  date_creation  datetime NOT NULL,
  tms            timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  sub_category   integer NOT NULL,
  label          varchar(255) NOT NULL,
  question       text NOT NULL,
  question_self  text NULL,
  inrs_position  integer NULL,
  reversed       smallint DEFAULT 0 NOT NULL,
  active         smallint DEFAULT 1 NOT NULL,
  fk_user_creat  integer NOT NULL,
  fk_user_modif  integer
) ENGINE=innodb;
