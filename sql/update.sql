UPDATE llx_extrafields SET type='sellist', param = 'a:1:{s:7:"options";a:1:{s:25:"digiriskdolibarr_risk:ref";N;}}', list='1' WHERE label='fk_risk';

-- 8.1.0
UPDATE `llx_digiriskdolibarr_digiriskelement` SET `status`= 1 WHERE `status` IS NULL;
UPDATE `llx_digiriskdolibarr_risksign` SET `status`= 1 WHERE `status` IS NULL;
UPDATE `llx_digiriskdolibarr_evaluator` SET `status`= 1 WHERE `status` IS NULL;
UPDATE `llx_digiriskdolibarr_risk` SET `status`= 1 WHERE `status` IS NULL;

-- 8.1.1
ALTER TABLE llx_digiriskdolibarr_preventionplan ADD prior_visit_date datetime;
ALTER TABLE llx_digiriskdolibarr_preventionplan ADD fk_project integer;

-- 8.2.0
ALTER TABLE `llx_digiriskdolibarr_digiriskelement` CHANGE `status` `status` SMALLINT(6) NULL DEFAULT '1';
ALTER TABLE `llx_digiriskdolibarr_risksign` CHANGE `status` `status` SMALLINT(6) NULL DEFAULT '1';
ALTER TABLE `llx_digiriskdolibarr_evaluator` CHANGE `status` `status` SMALLINT(6) NULL DEFAULT '1';
ALTER TABLE `llx_digiriskdolibarr_risk` CHANGE `status` `status` SMALLINT(6) NULL DEFAULT '1';

-- 8.2.1
ALTER TABLE llx_digiriskdolibarr_riskassessment ADD date_riskassessment datetime;
ALTER TABLE llx_digiriskdolibarr_digiriskelement ADD photo varchar(255);
ALTER TABLE llx_digiriskdolibarr_preventionplan_signature ADD stamp varchar(255);
ALTER TABLE llx_digiriskdolibarr_preventionplan ADD last_email_sent_date datetime;

-- 8.2.2
ALTER TABLE llx_digiriskdolibarr_digiriskelement ADD `rank` integer;

-- 8.3.0
ALTER TABLE llx_digiriskdolibarr_firepermit ADD last_email_sent_date datetime;
ALTER TABLE llx_digiriskdolibarr_firepermit ADD fk_project integer;

-- 8.5.0

DROP TABLE llx_digiriskdolibarr_preventionplan_signature;
DROP TABLE llx_digiriskdolibarr_firepermit_signature;

-- 9.0.0
ALTER TABLE llx_digiriskdolibarr_digiriskelement CHANGE rank `rank` integer;

-- 9.0.1
ALTER TABLE llx_digiriskdolibarr_accident ADD accident_location text;
ALTER TABLE llx_digiriskdolibarr_accident CHANGE `external_accident` `external_accident` SMALLINT(6) NULL DEFAULT '1';
-- ALTER TABLE llx_digiriskdolibarr_digiriskelement_extrafields ADD entity integer DEFAULT 1 NOT NULL;

-- 9.2.0
ALTER TABLE llx_digiriskdolibarr_digiriskelement CHANGE `rank` `ranks` INT(11) NULL DEFAULT NULL;

-- 9.3.0
ALTER TABLE llx_digiriskdolibarr_digiriskelement DROP COLUMN `rank`;
ALTER TABLE llx_digiriskdolibarr_accident ADD fk_standard integer AFTER fk_element;
ALTER TABLE llx_digiriskdolibarr_digiriskelement ADD UNIQUE uk_digiriskelement_ref (ref, entity);
ALTER TABLE llx_digiriskdolibarr_risk ADD UNIQUE uk_risk_ref (ref, entity);
ALTER TABLE llx_digiriskdolibarr_riskassessment ADD UNIQUE uk_riskassessment_ref (ref, entity);
ALTER TABLE llx_digiriskdolibarr_risksign ADD UNIQUE uk_risksign_ref (ref, entity);
ALTER TABLE llx_digiriskdolibarr_evaluator ADD UNIQUE uk_evaluator_ref (ref, entity);
ALTER TABLE llx_digiriskdolibarr_accident ADD UNIQUE uk_accident_ref (ref, entity);
ALTER TABLE llx_digiriskdolibarr_accident_lesion ADD UNIQUE uk_accident_lesion_ref (ref, entity);
ALTER TABLE llx_digiriskdolibarr_accident_workstop ADD UNIQUE uk_accident_workstop_ref (ref, entity);
ALTER TABLE llx_digiriskdolibarr_preventionplan ADD UNIQUE uk_preventionplan_ref (ref, entity);
ALTER TABLE llx_digiriskdolibarr_preventionplandet ADD UNIQUE uk_preventionplandet_ref (ref, entity);
ALTER TABLE llx_digiriskdolibarr_firepermit ADD UNIQUE uk_firepermit_ref (ref, entity);
ALTER TABLE llx_digiriskdolibarr_firepermitdet ADD UNIQUE uk_firepermitdet_ref (ref, entity);
ALTER TABLE llx_digiriskdolibarr_digiriskdocuments ADD UNIQUE uk_digiriskdocuments_ref (ref, entity);

-- 9.4.0
ALTER TABLE llx_digiriskdolibarr_accident_workstop ADD date_start_workstop DATETIME NULL AFTER workstop_days;

-- 9.5.0
ALTER TABLE llx_digiriskdolibarr_accident_workstop ADD date_end_workstop DATETIME NULL AFTER date_start_workstop;

-- 9.5.1
ALTER TABLE llx_digiriskdolibarr_object_signature CHANGE `signature` `signature` LONGTEXT;

-- 9.6.0
ALTER TABLE llx_digiriskdolibarr_evaluator ADD job VARCHAR(80) AFTER assignment_date;
ALTER TABLE llx_digiriskdolibarr_digiriskelement ADD show_in_selector BOOLEAN NOT NULL DEFAULT TRUE AFTER photo;
ALTER TABLE llx_digiriskdolibarr_accident_workstop ADD declaration_link text AFTER date_end_workstop;

-- 9.8.1
UPDATE llx_c_email_templates SET content = '__(QHSEService)__<br>__MYCOMPANY_NAME__<br>\r\n__MYCOMPANY_FULLADDRESS__<br>\r\n__MYCOMPANY_EMAIL__' WHERE label = '(TicketCreationSubject)';

-- 9.11.0
-- Danger category moves of 9.11.0 and 9.14.0 : run once by modDigiriskDolibarr::init() since update.sql is replayed
-- at every activation, where they moved the risks of 18 to 21 (vibrations, heurt, addictions, amiante) into 22

-- 9.11.1
ALTER TABLE llx_digiriskdolibarr_firepermitdet CHANGE  `use_equipment` `used_equipment` text;
DELETE FROM llx_c_action_trigger WHERE elementtype = 'informationssharing@digiriskdolibarr';
DELETE FROM llx_c_action_trigger WHERE elementtype = 'preventionplandocument@digiriskdolibarr';
DELETE FROM llx_c_action_trigger WHERE elementtype = 'legaldisplay@digiriskdolibarr';
DELETE FROM llx_c_action_trigger WHERE elementtype = 'groupmentdocument@digiriskdolibarr';
DELETE FROM llx_c_action_trigger WHERE elementtype = 'workunitdocument@digiriskdolibarr';
DELETE FROM llx_c_action_trigger WHERE elementtype = 'firepermitdocument@digiriskdolibarr';
DELETE FROM llx_c_action_trigger WHERE elementtype = 'listingrisksphoto@digiriskdolibarr';
DELETE FROM llx_c_action_trigger WHERE elementtype = 'riskassessmentdocument@digiriskdolibarr';
DELETE FROM llx_c_action_trigger WHERE elementtype = 'listingrisksaction@digiriskdolibarr';
DELETE FROM llx_c_action_trigger WHERE elementtype = 'digiriskelement@digiriskdolibarr';
DELETE FROM llx_c_action_trigger WHERE elementtype = 'digirisksignature@digiriskdolibarr';
DELETE FROM llx_c_action_trigger WHERE elementtype = 'preventionplan@digiriskdolibarr';

-- 9.12.0
UPDATE llx_digiriskdolibarr_object_signature SET role = 'MasterWorker'          WHERE role = 'PP_MAITRE_OEUVRE';
UPDATE llx_digiriskdolibarr_object_signature SET role = 'ExtSocietyResponsible' WHERE role = 'PP_EXT_SOCIETY_RESPONSIBLE';
UPDATE llx_digiriskdolibarr_object_signature SET role = 'ExtSocietyAttendant'   WHERE role = 'PP_EXT_SOCIETY_INTERVENANTS';
UPDATE llx_digiriskdolibarr_object_signature SET role = 'MasterWorker'          WHERE role = 'FP_MAITRE_OEUVRE';
UPDATE llx_digiriskdolibarr_object_signature SET role = 'ExtSocietyResponsible' WHERE role = 'FP_EXT_SOCIETY_RESPONSIBLE';
UPDATE llx_digiriskdolibarr_object_signature SET role = 'ExtSocietyAttendant'   WHERE role = 'FP_EXT_SOCIETY_INTERVENANTS';
UPDATE llx_digiriskdolibarr_object_signature SET role = 'Responsible'           WHERE role = 'ACC_USER_EMPLOYER';

UPDATE `llx_digiriskdolibarr_object_signature` SET module_name = 'digiriskdolibarr';
INSERT INTO `llx_saturne_object_signature` (entity, date_creation, tms, import_key, status, role, firstname, lastname, email, phone, society_name, signature_date, signature_location, signature_comment, element_id, element_type, module_name, signature, stamp, last_email_sent_date, signature_url, transaction_url, object_type, fk_object)
SELECT entity, date_creation, tms, import_key, status, role, firstname, lastname, email, phone, society_name, signature_date, signature_location, signature_comment, element_id, element_type, module_name, signature, stamp, last_email_sent_date, signature_url, transaction_url, object_type, fk_object FROM `llx_digiriskdolibarr_object_signature`;
DROP TABLE `llx_digiriskdolibarr_object_signature`;

UPDATE llx_saturne_object_signature SET role = 'ExtSocietyResponsible' WHERE role = 'PP_EXT_SOCIETY_RESPONSIBLE';
UPDATE llx_saturne_object_signature SET role = 'ExtSocietyAttendant'   WHERE role = 'PP_EXT_SOCIETY_INTERVENANTS';
UPDATE llx_saturne_object_signature SET role = 'MasterWorker'          WHERE role = 'PP_MAITRE_OEUVRE';
UPDATE llx_saturne_object_signature SET role = 'MasterWorker'          WHERE role = 'FP_MAITRE_OEUVRE';
UPDATE llx_saturne_object_signature SET role = 'ExtSocietyResponsible' WHERE role = 'FP_EXT_SOCIETY_RESPONSIBLE';
UPDATE llx_saturne_object_signature SET role = 'ExtSocietyAttendant'   WHERE role = 'FP_EXT_SOCIETY_INTERVENANTS';
UPDATE llx_saturne_object_signature SET role = 'Responsible'           WHERE role = 'ACC_USER_EMPLOYER';

UPDATE llx_saturne_object_signature SET role = 'MasterWorker'          WHERE role = 'MaitreOeuvre';
UPDATE llx_saturne_object_signature SET role = 'ExtSocietyResponsible' WHERE role = 'ExternalResponsible';
UPDATE llx_saturne_object_signature SET role = 'ExtSocietyAttendant'   WHERE role = 'Attendant';

UPDATE FROM llx_c_firepermit_attendants_role SET role = 'MasterWorker' WHERE ref = "InternalResponsible";
UPDATE FROM llx_c_firepermit_attendants_role SET role = 'ExtSocietyAttendant' WHERE ref = "Attendant";

UPDATE llx_digiriskdolibarr_digiriskresources SET ref = 'MasterWorker'            WHERE ref = 'PP_MAITRE_OEUVRE';
UPDATE llx_digiriskdolibarr_digiriskresources SET ref = 'ExtSocietyResponsible'   WHERE ref = 'PP_EXT_SOCIETY_RESPONSIBLE';
UPDATE llx_digiriskdolibarr_digiriskresources SET ref = 'ExtSocietyAttendant'     WHERE ref = 'PP_EXT_SOCIETY_INTERVENANTS';
UPDATE llx_digiriskdolibarr_digiriskresources SET ref = 'MasterWorker'            WHERE ref = 'FP_MAITRE_OEUVRE';
UPDATE llx_digiriskdolibarr_digiriskresources SET ref = 'ExtSocietyResponsible'   WHERE ref = 'FP_EXT_SOCIETY_RESPONSIBLE';
UPDATE llx_digiriskdolibarr_digiriskresources SET ref = 'ExtSocietyAttendant'     WHERE ref = 'FP_EXT_SOCIETY_INTERVENANTS';
UPDATE llx_digiriskdolibarr_digiriskresources SET ref = 'Responsible'             WHERE ref = 'ACC_USER_EMPLOYER';
UPDATE llx_digiriskdolibarr_digiriskresources SET ref = 'ExtSociety'              WHERE ref = 'PP_EXT_SOCIETY';
UPDATE llx_digiriskdolibarr_digiriskresources SET ref = 'LabourInspector'         WHERE ref = 'PP_LABOUR_INSPECTOR';
UPDATE llx_digiriskdolibarr_digiriskresources SET ref = 'LabourInspectorAssigned' WHERE ref = 'PP_LABOUR_INSPECTOR_ASSIGNED';
UPDATE llx_digiriskdolibarr_digiriskresources SET ref = 'ExtSociety'              WHERE ref = 'FP_EXT_SOCIETY';
UPDATE llx_digiriskdolibarr_digiriskresources SET ref = 'LabourInspector'         WHERE ref = 'FP_LABOUR_INSPECTOR';
UPDATE llx_digiriskdolibarr_digiriskresources SET ref = 'LabourInspectorAssigned' WHERE ref = 'FP_LABOUR_INSPECTOR_ASSIGNED';

ALTER TABLE llx_c_digiriskdolibarr_action_trigger DROP COLUMN `rang`;
ALTER TABLE llx_c_digiriskdolibarr_action_trigger ADD entity integer DEFAULT 1 AFTER rowid;
ALTER TABLE llx_c_digiriskdolibarr_action_trigger ADD active tinyint(4) DEFAULT 1 AFTER description;
ALTER TABLE llx_c_digiriskdolibarr_action_trigger ADD position integer DEFAULT 0 AFTER description;
ALTER TABLE llx_c_digiriskdolibarr_action_trigger CHANGE `code` `ref` varchar(128) NOT NULL;
-- Events added since: data.sql gives each one a rowid, already taken by another event on an older installation (issue #6279)
INSERT INTO llx_c_digiriskdolibarr_action_trigger (entity, elementtype, ref, label, description, active, position) SELECT 0, 'listingrisksdocument@digiriskdolibarr', 'LISTINGRISKSDOCUMENT_GENERATE', 'ListingRisksDocumentGenerated', 'Executed when a listing risks document is generated', 1, 81 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'LISTINGRISKSDOCUMENT_GENERATE');
INSERT INTO llx_c_digiriskdolibarr_action_trigger (entity, elementtype, ref, label, description, active, position) SELECT 0, 'listingrisksenvironmentalaction@digiriskdolibarr', 'LISTINGRISKSENVIRONMENTALACTION_GENERATE', 'ListingRisksEnvironmentalActionGenerated', 'Executed when a listing risks environmental action is generated', 1, 82 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'LISTINGRISKSENVIRONMENTALACTION_GENERATE');
INSERT INTO llx_c_digiriskdolibarr_action_trigger (entity, elementtype, ref, label, description, active, position) SELECT 0, 'auditreportdocument@digiriskdolibarr', 'AUDITREPORTDOCUMENT_GENERATE', 'AuditReportDocumentGenerated', 'Executed when a audit report document is generated', 1, 91 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'AUDITREPORTDOCUMENT_GENERATE');
INSERT INTO llx_c_digiriskdolibarr_action_trigger (entity, elementtype, ref, label, description, active, position) SELECT 0, 'rpsscope@digiriskdolibarr', 'RPSSCOPE_CREATE', 'RpsScopeCreated', 'Executed when a work unit is qualified for the psychosocial risks for the first time', 1, 645 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'RPSSCOPE_CREATE');
INSERT INTO llx_c_digiriskdolibarr_action_trigger (entity, elementtype, ref, label, description, active, position) SELECT 0, 'rpsscope@digiriskdolibarr', 'RPSSCOPE_MODIFY', 'RpsScopeModified', 'Executed when the psychosocial qualification of a work unit changes', 1, 646 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'RPSSCOPE_MODIFY');
ALTER TABLE `llx_digiriskdolibarr_object_signature` ADD module_name VARCHAR(128) NULL AFTER element_type;

-- 9.13.0

ALTER TABLE llx_digiriskdolibarr_accident CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE llx_digiriskdolibarr_accident_investigation CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE llx_digiriskdolibarr_accident_lesion CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE llx_digiriskdolibarr_accident_workstop CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE llx_digiriskdolibarr_accident_metadata CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE llx_digiriskdolibarr_digiriskelement CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE llx_digiriskdolibarr_firepermit CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE llx_digiriskdolibarr_firepermitdet CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE llx_digiriskdolibarr_preventionplan CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE llx_digiriskdolibarr_preventionplandet CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE llx_digiriskdolibarr_risk CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE llx_digiriskdolibarr_riskassessment CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE llx_digiriskdolibarr_risksign CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE llx_digiriskdolibarr_digiriskresources CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE llx_digiriskdolibarr_digiriskstandard CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE llx_digiriskdolibarr_evaluator CHANGE `tms` `tms` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE llx_digiriskdolibarr_accident_investigation ADD fk_project integer NULL AFTER fk_task;

ALTER TABLE llx_c_relative_location ADD position integer DEFAULT 0 AFTER active;
ALTER TABLE llx_c_lesion_localization ADD position integer DEFAULT 0 AFTER active;
ALTER TABLE llx_c_lesion_nature ADD position integer DEFAULT 0 AFTER active;

-- ALTER TABLE llx_digiriskdolibarr_preventionplan CHANGE `status` `status` INT(11) NOT NULL;
ALTER TABLE llx_digiriskdolibarr_preventionplan CHANGE `date_start` `date_start` DATETIME NULL;
ALTER TABLE llx_digiriskdolibarr_preventionplan CHANGE `fk_project` `fk_project` INT(11) NOT NULL;
ALTER TABLE llx_digiriskdolibarr_preventionplan DROP COLUMN `last_email_sent_date`;
ALTER TABLE llx_digiriskdolibarr_preventionplandet ADD status INTEGER NOT NULL AFTER tms;

-- ALTER TABLE llx_digiriskdolibarr_firepermit CHANGE `status` `status` INT(11) NOT NULL;
ALTER TABLE llx_digiriskdolibarr_firepermit CHANGE `date_start` `date_start` DATETIME NULL;
ALTER TABLE llx_digiriskdolibarr_firepermit CHANGE `fk_project` `fk_project` INT(11) NOT NULL;
ALTER TABLE llx_digiriskdolibarr_firepermit CHANGE `fk_preventionplan` `fk_preventionplan` INT(11) NOT NULL;
ALTER TABLE llx_digiriskdolibarr_firepermit DROP COLUMN `last_email_sent_date`;
ALTER TABLE llx_digiriskdolibarr_firepermitdet ADD status INTEGER NOT NULL AFTER tms;

ALTER TABLE llx_c_accident_investigation_attendants_role RENAME TO llx_c_accidentinvestigation_attendants_role;
ALTER TABLE llx_categorie_accident_investigation RENAME TO llx_categorie_accidentinvestigation;
ALTER TABLE llx_categorie_accidentinvestigation CHANGE `fk_accident_investigation` `fk_accidentinvestigation`;
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE elementtype = 'accident_investigation@digiriskdolibarr';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'ACCIDENT_WORKSTOP_CREATE';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'ACCIDENT_WORKSTOP_MODIFY';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'ACCIDENT_WORKSTOP_DELETE';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'ACCIDENT_LESION_CREATE';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'ACCIDENT_LESION_MODIFY';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'ACCIDENT_LESION_DELETE';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'PREVENTIONPLANSIGNATURE_ADDATTENDANT';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'FIREPERMITSIGNATURE_ADDATTENDANT';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'PREVENTIONPLAN_LOCKED';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'PREVENTIONPLAN_ARCHIVED';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'FIREPERMIT_LOCKED';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'FIREPERMIT_ARCHIVED';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'DIGIRISKSIGNATURE_SIGNED';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'DIGIRISKSIGNATURE_PENDING_SIGNATURE';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'DIGIRISKSIGNATURE_ABSENT';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'DIGIRISKSIGNATURE_DELETED';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'OPENINGHOURS_CREATE';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'ACCIDENT_INVESTIGATION_VALIDATE';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'ACCIDENT_INVESTIGATION_UNVALIDATE';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'ACCIDENT_INVESTIGATION_ARCHIVE';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'ACCIDENT_INVESTIGATION_LOCK';

UPDATE `llx_const` SET `value` = 'mod_accidentinvestigation_standard' WHERE `llx_const`.`name` = 'DIGIRISKDOLIBARR_ACCIDENTINVESTIGATION_ADDON';
UPDATE `llx_const` SET `value` = 'mod_accidentinvestigationdocument_standard' WHERE `llx_const`.`name` = 'DIGIRISKDOLIBARR_ACCIDENTINVESTIGATIONDOCUMENT_ADDON';
INSERT INTO llx_c_accidentinvestigation_attendants_role SELECT * FROM llx_c_accident_investigation_attendants_role;
INSERT INTO llx_categorie_accidentinvestigation SELECT * FROM llx_categorie_accident_investigation;
DROP TABLE llx_c_accident_investigation_attendants_role;
DROP TABLE llx_categorie_accident_investigation;

-- 9.14.0
ALTER TABLE llx_digiriskdolibarr_accident ADD fk_ticket integer;
ALTER TABLE llx_digiriskdolibarr_accident DROP COLUMN fk_user_victim;

-- 9.14.1
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'FIREPERMIT_INPROGRESS';
DELETE FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'PREVENTIONPLAN_INPROGRESS';

-- 9.15.0
-- Check if ref are duplicate and delete them
DELETE t1 FROM llx_c_digiriskdolibarr_action_trigger t1 JOIN llx_c_digiriskdolibarr_action_trigger t2 WHERE t1.rowid > t2.rowid AND t1.ref = t2.ref;

-- 10.0.0
ALTER TABLE `llx_digiriskdolibarr_risk` ADD `type` VARCHAR(255) NOT NULL DEFAULT 'risk' AFTER `description`;

-- 10.1.1
UPDATE llx_element_element SET targettype = 'digiriskdolibarr_digiriskelement' WHERE targettype = 'digiriskdolibarr_digiriskdolibar' AND sourcetype = 'digiriskdolibarr_risksign';

-- 21.0
ALTER TABLE llx_digiriskdolibarr_risk ADD `sub_category` VARCHAR(255) NULL DEFAULT NULL AFTER `category`;

ALTER TABLE llx_digiriskdolibarr_digiriskelement CHANGE import_key import_key VARCHAR(14) NULL DEFAULT NULL;

-- 21.x - digirisk_action_type migration
-- Migrate T1 subtasks -> curative (1)
UPDATE llx_projet_task_extrafields ef
INNER JOIN llx_projet_task t ON t.rowid = ef.fk_object
SET ef.digirisk_action_type = 1
WHERE t.label LIKE '% - T1 - %'
  AND (ef.digirisk_action_type IS NULL OR ef.digirisk_action_type = 0);

-- Migrate T2 subtasks -> corrective (2)
UPDATE llx_projet_task_extrafields ef
INNER JOIN llx_projet_task t ON t.rowid = ef.fk_object
SET ef.digirisk_action_type = 2
WHERE t.label LIKE '% - T2 - %'
  AND (ef.digirisk_action_type IS NULL OR ef.digirisk_action_type = 0);

-- Create missing extrafields rows
INSERT IGNORE INTO llx_projet_task_extrafields (fk_object, digirisk_action_type)
SELECT t.rowid,
  CASE
    WHEN t.label LIKE '% - T1 - %' THEN 1
    WHEN t.label LIKE '% - T2 - %' THEN 2
  END
FROM llx_projet_task t
LEFT JOIN llx_projet_task_extrafields ef ON ef.fk_object = t.rowid
WHERE ef.fk_object IS NULL
  AND (t.label LIKE '% - T1 - %' OR t.label LIKE '% - T2 - %');

-- 23.1.x - prevention plan public/private notes
ALTER TABLE llx_digiriskdolibarr_preventionplan ADD note_public text NULL AFTER cssct_intervention;
ALTER TABLE llx_digiriskdolibarr_preventionplan ADD note_private text NULL AFTER note_public;

-- 23.1.x - remove orphan const left by the deleted module_parts['tabs'] declaration
DELETE FROM llx_const WHERE name = 'MAIN_MODULE_DIGIRISKDOLIBARR_TABS';

-- 23.1.x - index used by the per-risk loading of risk assessments on the risk lists
ALTER TABLE llx_digiriskdolibarr_riskassessment ADD INDEX idx_digiriskdolibarr_riskassessment_fk_risk (fk_risk);

-- 23.1.x - enable the prefill of the risk description with the danger category name on every entity
UPDATE llx_const SET value = 1 WHERE name = 'DIGIRISKDOLIBARR_RISK_DESCRIPTION_PREFILL';

-- 23.1.x - product association with digiriskelement (issue #5103)
CREATE TABLE llx_digiriskdolibarr_digiriskelement_product(
	rowid            integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity           integer DEFAULT 1 NOT NULL,
	date_creation    datetime NOT NULL,
	tms              timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	fk_user_creat    integer NOT NULL,
	fk_user_modif    integer,
	fk_digiriskelement integer NOT NULL,
	fk_product       integer NOT NULL
) ENGINE=innodb;

ALTER TABLE llx_digiriskdolibarr_digiriskelement_product ADD INDEX idx_digiriskelement_product_fk_digiriskelement (fk_digiriskelement);
ALTER TABLE llx_digiriskdolibarr_digiriskelement_product ADD INDEX idx_digiriskelement_product_fk_product (fk_product);
ALTER TABLE llx_digiriskdolibarr_digiriskelement_product ADD CONSTRAINT fk_digiriskelement_product_digiriskelement FOREIGN KEY (fk_digiriskelement) REFERENCES llx_digiriskdolibarr_digiriskelement (rowid);
ALTER TABLE llx_digiriskdolibarr_digiriskelement_product ADD CONSTRAINT fk_digiriskelement_product_product FOREIGN KEY (fk_product) REFERENCES llx_product (rowid);

-- 23.3.x - ITAMAMI analysis fields on the accident investigation (issue #4624)
ALTER TABLE llx_digiriskdolibarr_accident_investigation ADD itamami_individual text NULL AFTER circumstances;
ALTER TABLE llx_digiriskdolibarr_accident_investigation ADD itamami_task text NULL AFTER itamami_individual;
ALTER TABLE llx_digiriskdolibarr_accident_investigation ADD itamami_activity text NULL AFTER itamami_task;
ALTER TABLE llx_digiriskdolibarr_accident_investigation ADD itamami_material text NULL AFTER itamami_activity;
ALTER TABLE llx_digiriskdolibarr_accident_investigation ADD itamami_environment text NULL AFTER itamami_material;

-- 23.5.x - fire watch rounds after hot work (issue #4835)
ALTER TABLE llx_digiriskdolibarr_firepermit ADD date_work_end datetime NULL AFTER fk_preventionplan;
ALTER TABLE llx_digiriskdolibarr_firepermit ADD firewatch_name varchar(255) NULL AFTER date_work_end;

-- 23.5.x - Restore the level 0 of gravity and exposure that PHP 7 saved as NULL (0 != '' was false): a factor 0 gives a cotation of 0 (issue #5384)
UPDATE llx_digiriskdolibarr_riskassessment SET gravite = COALESCE(gravite, 0), exposition = COALESCE(exposition, 0), cotation = 0 WHERE method = 'advanced' AND cotation IS NULL AND (gravite IS NULL OR exposition IS NULL) AND occurrence IS NOT NULL AND formation IS NOT NULL AND protection IS NOT NULL;

-- 23.5.1
CREATE TABLE IF NOT EXISTS llx_digiriskdolibarr_rpsscope(rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL, entity integer DEFAULT 1 NOT NULL, date_creation datetime NOT NULL, tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, fk_element integer NOT NULL, concerned smallint DEFAULT -1 NOT NULL, reason text, fk_user_modif integer) ENGINE=innodb;
CREATE TABLE IF NOT EXISTS llx_digiriskdolibarr_rpsanswer(rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL, entity integer DEFAULT 1 NOT NULL, date_creation datetime NOT NULL, tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, fk_riskassessment integer NOT NULL, criterion integer NOT NULL, criterion_label varchar(255), sub_category integer NOT NULL, scale smallint NOT NULL, cotation integer NOT NULL, comment text, fk_user_creat integer NOT NULL) ENGINE=innodb;

-- 23.5.x - modeles PDF natifs du document unique : le DU en PDF, son mode d'emploi et la presentation CSE.
-- Les trois s'ajoutent au selecteur de generation du document unique, a cote du gabarit ODT.
-- ON DUPLICATE KEY : llx_document_model porte un index unique sur (nom, type, entity), rejouer
-- le fichier ne doit pas echouer ni dupliquer la ligne.
-- Le DU simplifie (riskassessmentdocumentsynthesis) est retire au profit du mode d'emploi.
DELETE FROM llx_document_model WHERE nom = 'riskassessmentdocumentsynthesis' AND type = 'riskassessmentdocument';
INSERT INTO llx_document_model (nom, type, entity, libelle, description) VALUES ('riskassessmentdocumentpdf', 'riskassessmentdocument', 1, 'DU-A4-PORTRAIT', NULL) ON DUPLICATE KEY UPDATE libelle = VALUES(libelle);
INSERT INTO llx_document_model (nom, type, entity, libelle, description) VALUES ('riskassessmentdocumentguide', 'riskassessmentdocument', 1, 'DU-MODE-EMPLOI-A4', NULL) ON DUPLICATE KEY UPDATE libelle = VALUES(libelle);
INSERT INTO llx_document_model (nom, type, entity, libelle, description) VALUES ('csepresentationdocument', 'riskassessmentdocument', 1, 'DU-PRESENTATION-16-9', NULL) ON DUPLICATE KEY UPDATE libelle = VALUES(libelle);

-- 23.6.x - Share of the company workforce present in each GP/UT, NULL while it is not entered (issue #5541)
ALTER TABLE llx_digiriskdolibarr_digiriskelement ADD people_percentage double(24,8) NULL AFTER show_in_selector;

-- 23.7.x - Complete risk assessment document in native PDF: the chapters and tables of the ODT template
INSERT INTO llx_document_model (nom, type, entity, libelle, description) VALUES ('riskassessmentdocumentclassic', 'riskassessmentdocument', 1, 'DU PDF', NULL) ON DUPLICATE KEY UPDATE libelle = VALUES(libelle);

-- 23.12.x - The REST API technical account created by the setup wizard (one per entity in older versions) is not an
-- employee: counted in the workforce, it raised the frequency rate and the share of each GP/UT (issue #2780)
UPDATE llx_user SET employee = 0 WHERE login = 'USERAPI' AND lastname = 'API' AND firstname = 'REST' AND employee = 1;

-- 23.12.x - The ODT template of the risk assessment document is withdrawn, the DU PDF takes over. Every entity that had
-- the ODT model gets the DU PDF before the ODT row goes, so none is left without a model to generate its document,
-- and a default model still set to the ODT moves to the DU PDF (issue #5968)
INSERT IGNORE INTO llx_document_model (nom, type, entity, libelle, description) SELECT 'riskassessmentdocumentclassic', 'riskassessmentdocument', dm.entity, 'DU PDF', NULL FROM llx_document_model AS dm WHERE dm.nom = 'riskassessmentdocument_odt' AND dm.type = 'riskassessmentdocument';
DELETE FROM llx_document_model WHERE nom = 'riskassessmentdocument_odt' AND type = 'riskassessmentdocument';
UPDATE llx_const SET value = 'riskassessmentdocumentclassic' WHERE name = 'DIGIRISKDOLIBARR_RISKASSESSMENTDOCUMENT_DEFAULT_MODEL' AND value = 'riskassessmentdocument_odt';

-- 23.12.x - The ticket fields added from the configuration of the categories were created visible on the list and the
-- card only (5), which the core leaves out when it reads a form: what a declarant typed or picked in them on the public
-- interface was never saved. Visible everywhere (1), as the fields of the module are (issue #6003)
UPDATE llx_extrafields SET list = '1' WHERE elementtype = 'ticket' AND list IN ('5', '-5') AND LEFT(name, 24) = 'digiriskdolibarr_ticket_';

-- 23.12.x - RPS questionnaires (issue #6034): number of answers accepted per work unit, proposed from its exposed headcount,
-- method of the questions of a session (grid: the RPS-DU grid, point: one question per factor)
ALTER TABLE llx_digiriskdolibarr_rpssession_element ADD max_answers integer NULL AFTER fk_riskassessment;
ALTER TABLE llx_digiriskdolibarr_rpssession ADD method varchar(16) DEFAULT 'grid' NOT NULL AFTER fk_exposuregroup;

-- 23.13.x - The CSE presentation of the risk assessment document is now its presentation: it is not always meant for a
-- CSE. The INSERT of 23.5.x only renames the model of the entity 1 (issue #6080)
UPDATE llx_document_model SET libelle = 'DU-PRESENTATION-16-9' WHERE nom = 'csepresentationdocument' AND type = 'riskassessmentdocument';

-- 23.14.x - RPS questionnaires: comment of the employee on each question (issue #6088)
ALTER TABLE llx_digiriskdolibarr_rpsresponse ADD question_comments mediumtext NULL AFTER answers;

-- 23.15.x - Referents among the evaluators of a GP/UT, marked by a star on their line (issue #4353)
ALTER TABLE llx_digiriskdolibarr_evaluator ADD is_referent smallint DEFAULT 0 NOT NULL AFTER job;

-- 23.15.x - Dates of an accident investigation: as timestamp, they were mandatory in the tables created by a MySQL or a
-- MariaDB where a timestamp is not null unless told otherwise, and the investigation was refused without them (issue #6254)
ALTER TABLE llx_digiriskdolibarr_accident_investigation MODIFY COLUMN date_start datetime NULL;
ALTER TABLE llx_digiriskdolibarr_accident_investigation MODIFY COLUMN date_end datetime NULL;

-- 23.15.x - Rate of permanent incapacity of an accident, in percent, summed up by the gravity index (issue #4346)
ALTER TABLE llx_digiriskdolibarr_accident ADD incapacity_rate double(5,2) NULL AFTER description;

-- 23.15.x - Danger category of the INRS an accident comes from, by its position, as the risks have it (issue #4347)
ALTER TABLE llx_digiriskdolibarr_accident ADD danger_category integer NULL AFTER accident_date;

-- 23.15.x - Last review of a GP/UT left unchanged: its date, and the user who confirmed it (issue #6154)
ALTER TABLE llx_digiriskdolibarr_digiriskelement ADD date_review datetime NULL AFTER people_percentage;
ALTER TABLE llx_digiriskdolibarr_digiriskelement ADD fk_user_review integer NULL AFTER date_review;
-- Its line among the events of the agenda: the rowid of data.sql is already taken on an older installation
INSERT INTO llx_c_digiriskdolibarr_action_trigger (entity, elementtype, ref, label, description, active, position) SELECT 0, 'digiriskelement@digiriskdolibarr', 'DIGIRISKELEMENT_REVIEW', 'DigiriskElementReviewed', 'Executed when the review of a digirisk element left unchanged is confirmed', 1, 285 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM llx_c_digiriskdolibarr_action_trigger WHERE ref = 'DIGIRISKELEMENT_REVIEW');
