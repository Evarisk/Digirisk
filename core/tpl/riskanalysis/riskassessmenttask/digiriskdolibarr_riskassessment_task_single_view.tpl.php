<?php
// The fields of a card are edited in place, as on the kanban of the action plan (#6171), with the editors of the actions
// tabs (js/modules/actions.js): a click on a value opens its editor, filled with the raw value
$taskEditable = $permissiontoadd && $contextpage != 'sharedrisk' && $contextpage != 'inheritedrisk';
$taskCell     = static function (string $field, string $value, string $html, string $fieldLabel) use ($taskEditable, $langs): string {
	if (!$taskEditable) {
		return $html;
	}

	return '<span class="digirisk-actions-cell" data-field="' . $field . '" data-value="' . dol_escape_htmltag($value) . '" title="' . dol_escape_htmltag($fieldLabel . ' - ' . $langs->transnoentities('ClickToEdit')) . '">' . $html . '</span>';
};
?>
<div class="table-cell riskassessment-task-container riskassessment-task-container-<?php echo $related_task->id ?>" value="<?php echo $related_task->ref ?>" data-task-id="<?php echo $related_task->id ?>">
	<input type="hidden" class="labelForDelete" value="<?php echo $langs->trans('DeleteTask') . ' ' . $related_task->ref . ' ?'; ?>">
	<div class="riskassessment-task-single-content riskassessment-task-single-content-<?php echo $risk->id ?>" value="<?php echo $related_task->id ?>">
		<div class="riskassessment-task-single riskassessment-task-single-<?php echo $related_task->id ?> wpeo-table table-row">
			<div class="riskassessment-task-content table-cell">
				<div class="riskassessment-task-data">
					<?php // An unfinished task whose shown deadline has passed
					$taskLate     = ($taskEditable || getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_TASK_END_DATE')) && !empty($related_task->datee) && $related_task->datee < dol_now() && $task_progress < 100;
					$taskLateHtml = $taskLate ? ' (' . $langs->trans('RiskTaskLate') . ')' : '';
					if ($taskEditable) :
						// The dates to edit are both shown, as on the kanban of the action plan: the settings that choose the ones
						// shown are for the readers and the documents. The creation date stays told by the icon
						foreach (['date_start' => ['dateo', 'fa-calendar-plus', 'DateStart'], 'date_end' => ['datee', 'fa-calendar-check', 'Deadline']] as $dateField => [$dateProperty, $datePicto, $dateLabel]) :
							$taskDate = $related_task->$dateProperty; ?>
							<span class="riskassessment-task-date<?php echo $taskLate && $dateField == 'date_end' ? ' riskassessment-task-date-late' : ''; ?>">
								<i class="fas <?php echo $datePicto; ?>" title="<?php echo dol_escape_htmltag($dateField == 'date_start' ? $langs->transnoentities('DateCreation') . ' : ' . date('d/m/Y', $related_task->datec) : $langs->transnoentities($dateLabel)); ?>"></i>
								<?php echo $taskCell($dateField, !empty($taskDate) ? date('Y-m-d', $taskDate) : '', !empty($taskDate) ? date('d/m/Y', $taskDate) : '<span class="riskassessment-task-initials riskassessment-task-initials-empty">+</span>', $langs->transnoentities($dateLabel)) . ($dateField == 'date_end' ? $taskLateHtml : ''); ?>
							</span>
						<?php endforeach;
					else : ?>
						<span class="riskassessment-task-date<?php echo $taskLate ? ' riskassessment-task-date-late' : ''; ?>">
							<i class="fas fa-calendar-alt"></i> <?php echo date('d/m/Y', ((getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_TASK_START_DATE') && ( ! empty($related_task->dateo))) ? $related_task->dateo : $related_task->datec)) . ((getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_TASK_END_DATE') && ( ! empty($related_task->datee))) ? ' - ' . date('d/m/Y', $related_task->datee) : '') . $taskLateHtml; ?>
						</span>
					<?php endif; ?>
					<span class="riskassessment-task-timespent  riskassessment-total-task-timespent-<?php echo $related_task->id ?>">
						<?php $allTimeSpentArray = $timeSpentSortedByTasks[$related_task->id] ?? [];
						$allTimeSpent = 0;
						if (is_array($allTimeSpentArray) && !empty($allTimeSpentArray)) {
							foreach ($allTimeSpentArray as $timespent) {
								$allTimeSpent += $timespent->timespent_duration;
							}
						}
						require_once DOL_DOCUMENT_ROOT . '/ecm/class/ecmfiles.class.php';
						// This task fragment is rendered twice per task (inline card + list modal);
						// cache the linked-files count per task id to avoid re-querying ecm_files each time.
						if (!isset($taskLinkedFilesCountCache)) {
							$taskLinkedFilesCountCache = [];
						}
						if (!isset($taskLinkedFilesCountCache[$related_task->id])) {
							$ecmfiles = new EcmFiles($db);
							$ecmfiles->fetchAll('', '', 0, 0, "(t.src_object_type:=:'projet_task') AND (t.src_object_id:=:{$related_task->id})");
							$taskLinkedFilesCountCache[$related_task->id] = count($ecmfiles->lines);
						}
						$linkedFilesCount = $taskLinkedFilesCountCache[$related_task->id];
						?>
						<?php // In hours, the unit the planned workload is typed in
						$plannedWorkload = convertSecondToTime((int) $related_task->planned_workload, 'allhourmin'); ?>
						<i class="fas fa-clock"></i> <?php echo convertSecondToTime((int) $allTimeSpent, 'allhourmin') . '/' . $taskCell('planned_workload', $related_task->planned_workload > 0 ? $plannedWorkload : '', $plannedWorkload, $langs->transnoentities('PlannedWorkload')); ?>
					</span>
					<?php // The cents typed are shown, a round amount has none ?>
					<span class="riskassessment-task-budget"><i class="fas fa-coins"></i> <?php echo $taskCell('budget', (string) price2num($related_task->budget_amount), price($related_task->budget_amount, 0, $langs, 1, 0, -1, $conf->currency), $langs->transnoentities('Budget')); ?></span>
					<?php // A progress computed from the time spent cannot be edited
					$progressHtml = ($task_progress ?: 0) . ' %'; ?>
					<span class="riskassessment-task-progress <?php echo $related_task->getTaskProgressColorClass($task_progress); ?>"><?php echo getDolGlobalInt('DIGIRISKDOLIBARR_SHOW_TASK_CALCULATED_PROGRESS') ? $progressHtml : $taskCell('progress', (string) (int) $related_task->progress, $progressHtml, $langs->transnoentities('TaskDeclaredProgress')); ?></span>
					<span class="riskassessment-taks-linked-files badge badge-secondary classfortooltip" title="<?php echo $langs->transnoentities('NumberOfLinkedFiles') ?>"><?php echo $linkedFilesCount; ?></span>
                    <?php
                    // Same double-render as above: cache the task contacts per task id so
                    // liste_contact() is not executed twice per task.
                    if (!isset($taskContactsCache)) {
                        $taskContactsCache = [];
                    }
                    if (!isset($taskContactsCache[$related_task->id])) {
                        $taskContactsCache[$related_task->id] = array_merge(
                            $related_task->liste_contact(-1, 'internal'),
                            $related_task->liste_contact()
                        );
                    }
                    $taskContacts    = $taskContactsCache[$related_task->id];
                    $taskContributor = [];
                    $taskExecutive   = [];

                    foreach ($taskContacts as $contact) {
                        if ($contact['code'] === 'TASKCONTRIBUTOR') {
                            $taskContributor[] = $contact;
                        } elseif ($contact['code'] === 'TASKEXECUTIVE') {
                            $taskExecutive[] = $contact;
                        }
                    }
                    // Initials only: the names and photos took up to three lines per task. getNomUrl() has no such
                    // mode, so its link and tooltip are kept and only its name gives way to the initials. A role
                    // nobody holds is left out rather than marked "no data", or a "+" to give it when it can be edited:
                    // a click then opens the list of the users, so the initials lose their link
                    $taskRoles = [
                        'executive'    => [$taskExecutive, 'fa-user-tie', 'assignee', $langs->transnoentities('Responsible')],
                        'contributors' => [$taskContributor, 'fa-users', 'contributors', $langs->transnoentities('TypeContact_project_task_internal_TASKCONTRIBUTOR')],
                    ];
                    foreach ($taskRoles as $taskRole => [$taskRoleContacts, $taskRolePicto, $taskRoleField, $taskRoleLabel]) {
                        if (empty($taskRoleContacts) && !$taskEditable) {
                            continue;
                        }
                        $taskRoleHtml  = '';
                        $taskRoleUsers = [];
                        foreach ($taskRoleContacts as $contact) {
                            // An external contact is no user: its id is the one of somebody else among them
                            $isUser      = $contact['source'] == 'internal';
                            $userAuthor  = $isUser ? $usersList[$contact['id'] ?: $user->id] : null;
                            $contactName = $isUser ? $userAuthor->getFullName($langs) : dolGetFirstLastname($contact['firstname'], $contact['lastname']);
                            $initials    = dol_escape_htmltag(dol_strtoupper(dol_substr(dolGetFirstLetters($contactName), 0, 3)));
                            if ($isUser) {
                                $taskRoleUsers[$contact['rowid']] = (int) $contact['id'];
                            }
                            // The link of a user tells its name, its initials alone do not
                            $taskRoleHtml .= '<span class="riskassessment-task-initials"' . ($isUser && !$taskEditable ? '' : ' title="' . dol_escape_htmltag($contactName) . '"') . '>';
                            $taskRoleHtml .= !$isUser ? $initials : preg_replace_callback('/(<span class="nopadding usertext[^"]*">)[^<]*(<\/span>)/', function ($userText) use ($initials) {
                                return $userText[1] . $initials . $userText[2];
                            }, $userAuthor->getNomUrl(0, $taskEditable ? 'nolink' : ''), 1);
                            $taskRoleHtml .= '</span>';
                        }
                        if ($taskRoleHtml === '') {
                            $taskRoleHtml = '<span class="riskassessment-task-initials riskassessment-task-initials-empty">+</span>';
                        }
                        // The editor of the responsible replaces the first one given, see digiriskdolibarr_set_action_assignee()
                        ksort($taskRoleUsers);
                        $taskRoleValue = $taskRoleField == 'assignee' ? (string) (reset($taskRoleUsers) ?: 0) : implode(',', $taskRoleUsers);
                        echo '<span class="riskassessment-task-' . $taskRole . '"><i class="fas ' . $taskRolePicto . '"></i>' . $taskCell($taskRoleField, $taskRoleValue, $taskRoleHtml, $taskRoleLabel) . '</span>';
                    }
                    ?>
				</div>
				<div class="riskassessment-task-title">
					<?php if ($contextpage != 'sharedrisk' && $contextpage != 'inheritedrisk' && !$conf->global->DIGIRISKDOLIBARR_SHOW_TASK_CALCULATED_PROGRESS) : ?>
						<span class="riskassessment-task-progress-checkbox <?php echo ($contextpage != 'sharedrisk' && $contextpage != 'inheritedrisk') ? '' : 'riskassessment-task-progress-checkbox-readonly'?>">
							<input type="checkbox" id="" class="riskassessment-task-progress-checkbox<?php echo $related_task->id; echo($task_progress == 100) ? ' progress-checkbox-check' : ' progress-checkbox-uncheck' ?>" name="progress-checkbox" value="" <?php echo ($task_progress == 100) ? 'checked' : ''; ?>>
						</span>
					<?php endif; ?>
					<span class="riskassessment-task-reference" value="<?php echo $related_task->ref ?>"><?php echo digiriskdolibarr_task_get_nom_url($related_task); ?></span>
					<span class="riskassessment-task-author-label" title="<?php echo dol_escape_htmltag($related_task->label); ?>">
						<?php echo $taskCell('label', (string) $related_task->label, dol_escape_htmltag(dol_trunc($related_task->label, 255)), $langs->transnoentities('Label')); ?>
					</span>
				</div>
			</div>
			<!-- BUTTON MODAL RISK ASSESSMENT TASK EDIT  -->
			<?php if ($contextpage != 'sharedrisk' && $contextpage != 'inheritedrisk') : ?>
				<div class="table-cell riskassessment-task-actions wpeo-gridlayout grid-2 grid-gap-0">
					<?php if ($permissiontoadd) : ?>
						<div class="wpeo-button button-square-40 button-transparent modal-open" value="<?php echo $related_task->id ?>">
							<input type="hidden" class="modal-options" data-modal-to-open="risk_assessment_task_edit<?php echo $related_task->id; ?>" data-from-id="<?php echo $related_task->id; ?>" data-from-type="riskassessmenttask" data-from-subtype="photo" data-from-subdir="" data-photo-class="riskassessment-from-riskassessment-create-<?php echo $risk->id; ?>"/>
							<i class="fas fa-pencil-alt button-icon"></i>
						</div>
					<?php else : ?>
						<div class="wpeo-button button-square-40 button-grey wpeo-tooltip-event" aria-label="<?php echo $langs->trans('PermissionDenied'); ?>" value="<?php echo $related_task->id ?>">
							<i class="fas fa-pencil-alt button-icon"></i>
						</div>
					<?php endif; ?>
					<?php if ($permissiontodelete) : ?>
						<div class="riskassessment-task-delete wpeo-button button-square-40 button-transparent" value="<?php echo $related_task->id ?>">
							<i class="fas fa-trash button-icon"></i>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>
