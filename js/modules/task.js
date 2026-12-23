
/**
 * Initialise l'objet "riskassessmenttask" ainsi que la méthode "init" obligatoire pour la bibliothèque DigiriskDolibarr.
 *
 * @since   1.0.0
 * @version 1.0.0
 */
window.digiriskdolibarr.riskassessmenttask = {};

/**
 * Tasks of a risk sent back while another of their fields is being edited, by risk id.
 *
 * @type {Object<string, string>}
 */
window.digiriskdolibarr.riskassessmenttask.pendingTasks = {};

/**
 * La méthode appelée automatiquement par la bibliothèque DigiriskDolibarr.
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.init = function() {
	window.digiriskdolibarr.riskassessmenttask.event();
};

/**
 * La méthode contenant tous les événements pour le riskassessment-task.
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.event = function() {
	$( document ).on( 'input', '.riskassessment-task-label', window.digiriskdolibarr.riskassessmenttask.fillRiskAssessmentTaskLabel);
	$( document ).on( 'click', '.riskassessment-task-create', window.digiriskdolibarr.riskassessmenttask.createRiskAssessmentTask);
	$( document ).on( 'click', '.riskassessment-task-save', window.digiriskdolibarr.riskassessmenttask.saveRiskAssessmentTask);
	$( document ).on( 'click', '.riskassessment-task-delete', window.digiriskdolibarr.riskassessmenttask.deleteRiskAssessmentTask );
	$( document ).on( 'click', '.riskassessment-task-timespent-create', window.digiriskdolibarr.riskassessmenttask.createRiskAssessmentTaskTimeSpent);
	$( document ).on( 'click', '.riskassessment-task-timespent-save', window.digiriskdolibarr.riskassessmenttask.saveRiskAssessmentTaskTimeSpent);
	$( document ).on( 'click', '.riskassessment-task-timespent-delete', window.digiriskdolibarr.riskassessmenttask.deleteRiskAssessmentTaskTimeSpent );
	$( document ).on( 'click', '.riskassessment-task-progress-checkbox:not(.riskassessment-task-progress-checkbox-readonly)', window.digiriskdolibarr.riskassessmenttask.checkTaskProgress );
	$( document ).on( 'change', '#RiskassessmentTaskTimespentDatehour', window.digiriskdolibarr.riskassessmenttask.selectRiskassessmentTaskTimespentDateHour );
	$( document ).on( 'change', '#RiskassessmentTaskTimespentDatemin', window.digiriskdolibarr.riskassessmenttask.selectRiskassessmentTaskTimespentDateMin );
	$( document ).on( 'input', 'input.riskassessment-task-label', window.digiriskdolibarr.riskassessmenttask.countRiskAssessmentTaskLabel );
	$( document ).on( 'click', '.listingHeaderTaskTooltip', window.digiriskdolibarr.riskassessmenttask.redirectOnSharedTaskConfig );
	$( document ).on( 'click', '.risk-reassess-proposal__open', window.digiriskdolibarr.riskassessmenttask.openReassessment );
	$( document ).on( 'click', '.risk-reassess-proposal__dismiss', function() {
		$(this).closest('.risk-reassess-proposal').remove();
	});
	$( document ).on( 'click', '.risk-reassess-proposal__stop, .risk-reassess-stopped__resume', window.digiriskdolibarr.riskassessmenttask.setReassessProposal );
	// Fields of the cards edited in place (#6171), by the editors of the actions tabs
	$( document ).on( 'click', '.riskassessment-tasks .digirisk-actions-cell', window.digiriskdolibarr.actions.editCell );
	$( document ).on( 'digiriskActionsCellLeft', '.riskassessment-tasks', window.digiriskdolibarr.riskassessmenttask.refreshPendingTasks );
};

/**
 * Show a field edited in place in the card of a task, then the tasks of the risk sent back: the dates, the counter of the
 * tasks done and the edit modal follow the field. A task now done offers to assess the risk again.
 *
 * @param  {jQuery}          $cell  Cell of the field.
 * @param  {string}          riskId Id of the risk.
 * @param  {number}          taskId Id of the task.
 * @param  {string}          field  Field saved.
 * @param  {string|string[]} value  Value saved.
 * @param  {string}          resp   HTML of the tasks of the risk.
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.fieldSaved = function ( $cell, riskId, taskId, field, value, resp ) {
	// A task done leaves the list when the setting says so: without its new cell, the old one only stops being edited
	let newCard = $('<div>').append($.parseHTML(resp)).find('.riskassessment-task-container-' + taskId).first();
	$cell.removeClass('digirisk-actions-cell--editing digirisk-actions-cell--saving');
	if (newCard.length) {
		$cell.replaceWith(newCard.find('[data-field="' + field + '"]').clone());
	}

	window.digiriskdolibarr.riskassessmenttask.refreshTasks(riskId, resp);

	// The task can be linked to other risks of the list (#5878)
	if (newCard.length) {
		$('.riskassessment-task-container-' + taskId).not('.riskassessment-tasks' + riskId + ' *').not(':has(.digirisk-actions-cell--editing)').replaceWith(function() {
			return newCard.clone();
		});
	}

	window.digiriskdolibarr.actions.showSaved($('.riskassessment-task-container-' + taskId + ' [data-field="' + field + '"]').not('.digirisk-actions-cell--editing'));

	if (field === 'progress' && parseInt(value, 10) >= 100) {
		window.digiriskdolibarr.riskassessmenttask.proposeReassessment(riskId);
	}
};

/**
 * Refresh the tasks of a risk in its row, its modal left open if it was. While one of their fields is being edited, they
 * wait for it to be saved or left, else what is being typed would be lost with it.
 *
 * @param  {string} riskId Id of the risk.
 * @param  {string} html   HTML of the tasks of the risk.
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.refreshTasks = function ( riskId, html ) {
	let tasks = $('.riskassessment-tasks' + riskId);
	if (tasks.find('.digirisk-actions-cell--editing').length) {
		window.digiriskdolibarr.riskassessmenttask.pendingTasks[riskId] = html;
		return;
	}
	delete window.digiriskdolibarr.riskassessmenttask.pendingTasks[riskId];

	let openModals = tasks.find('.wpeo-modal.modal-active').map(function() {
		return this.id;
	}).get();

	tasks.replaceWith(html);
	openModals.forEach(function(modalId) {
		$('#' + modalId).addClass('modal-active');
	});
};

/**
 * Refresh the tasks of the risk that were waiting for the field just left.
 *
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.refreshPendingTasks = function () {
	let riskId = $(this).attr('value');
	if (window.digiriskdolibarr.riskassessmenttask.pendingTasks[riskId]) {
		window.digiriskdolibarr.riskassessmenttask.refreshTasks(riskId, window.digiriskdolibarr.riskassessmenttask.pendingTasks[riskId]);
	}
};

/**
 * Offer to assess a risk again, in its row, once one of its tasks is done (#5644). Nothing is offered when
 * the row has no button to add an assessment: no right to, or a shared or inherited risk.
 *
 * @param  {string|number} riskId Id of the risk
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.proposeReassessment = function ( riskId ) {
	let addButton = $('#risk_row_' + riskId + ' .risk-evaluation-add').first();
	let template  = document.getElementById('riskReassessProposal');
	if (!addButton.length || !template) {
		return;
	}

	let proposal = $(template.content.firstElementChild.cloneNode(true)).attr('data-risk-id', riskId);
	$('#risk_row_' + riskId + ' .risk-reassess-proposal').remove();
	addButton.closest('.table-cell-header').after(proposal);
};

/**
 * Open the assessment modal of the risk the proposal is about, as its add button does.
 *
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.openReassessment = function () {
	let proposal = $(this).closest('.risk-reassess-proposal');
	let riskId   = proposal.attr('data-risk-id');

	proposal.remove();
	$('#risk_row_' + riskId + ' .risk-evaluation-add').first().trigger('click');
};

/**
 * Stop the offers to assess a risk again once a task is done, or get them back, for the current user only (#6137).
 *
 * The page posted back holds the offers as they are now shown, the template of the next ones and the line to get them
 * back. The offers about an outdated assessment are not concerned and stay.
 *
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.setReassessProposal = function () {
	let button = $(this);
	let label  = button.text().trim();

	button.prop('disabled', true);

	$.ajax({
		url: document.URL,
		type: 'POST',
		data: { action: 'setReassessProposal', enabled: button.hasClass('risk-reassess-stopped__resume') ? 1 : 0, token: window.saturne.toolbox.getToken() },
		success: function ( resp ) {
			let page = $(resp);

			$('#riskReassessProposal').remove();
			$('.risk-reassess-stopped').first().before(page.find('#riskReassessProposal')).replaceWith(page.find('.risk-reassess-stopped').first());

			$('.risk-reassess-proposal:not(.risk-reassess-proposal--outdated)').remove();
			page.find('.risk-reassess-proposal').each(function () {
				let row = $('#risk_row_' + $(this).attr('data-risk-id'));
				if (!row.find('.risk-reassess-proposal').length) {
					row.find('.risk-evaluation-add').first().closest('.table-cell-header').after(this);
				}
			});
		},
		error: function () {
			button.prop('disabled', false);
			$('.messageErrorRiskList').find('.notice-title').text(label);
			$('.messageErrorRiskList').removeClass('hidden');
		}
	});
};

/**
 * Fill riskassessmenttask label
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  {MouseEvent} event [description]
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.fillRiskAssessmentTaskLabel = function( event ) {
	var elementParent = $(this).closest('.modal-container');

	window.digiriskdolibarr.riskassessmenttask.haveDataInInput(elementParent);
};

/**
 * Check value on riskAssessmentTask.
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  elementParent --- Parent element
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.haveDataInInput = function( elementParent ) {
	var element = elementParent.parent().parent();

	if (element.hasClass('riskassessment-task-add-modal')) {
		var riskassessmenttasklabel = element.find('input[name="label"]').val();
		if ( riskassessmenttasklabel.length ) {
			element.find('.button-disable').removeClass('button-disable');
		}
	}
};

/**
 * Action create task.
 *
 * @since   1.0.0
 * @version 9.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.createRiskAssessmentTask = function ( event ) {
	let token = window.saturne.toolbox.getToken()

	let element      = $(this).closest('.riskassessment-task-add-modal');
	var riskToAssign = element.find('.modal-risk').attr('value');
	let single       = element.find('.riskassessment-task-container');

	let taskText = single.find('.riskassessment-task-label').val()
	taskText     = window.digiriskdolibarr.risk.sanitizeBeforeRequest(taskText)

	let dateStart  = single.find('#RiskassessmentTaskDateStart' + riskToAssign).val();
	let hourStart  = single.find('#RiskassessmentTaskDateStart' + riskToAssign + 'hour').val();
	let minStart   = single.find('#RiskassessmentTaskDateStart' + riskToAssign + 'min').val();
	let dateEnd    = single.find('#RiskassessmentTaskDateEnd' + riskToAssign).val();
	let hourEnd    = single.find('#RiskassessmentTaskDateEnd' + riskToAssign + 'hour').val();
	let minEnd     = single.find('#RiskassessmentTaskDateEnd' + riskToAssign + 'min').val();
	let budget     = single.find('.riskassessment-task-budget').val();
  let executiveId= single.find('.executiveSelect').val();
	// Planned workload in hours (#3018), empty when not entered
	let plannedWorkload = single.find('.riskassessment-task-planned-workload').val();

	window.saturne.loader.display($(this));
	window.saturne.loader.display($('.riskassessment-tasks' + riskToAssign));

	$.ajax({
		url: document.URL + '&action=addRiskAssessmentTask&token='+token,
		type: "POST",
		data: JSON.stringify({
			tasktitle: taskText,
			dateStart: dateStart,
			hourStart: hourStart,
			minStart: minStart,
			dateEnd: dateEnd,
			hourEnd: hourEnd,
			minEnd: minEnd,
			budget: budget,
			plannedWorkload: plannedWorkload,
			riskToAssign: riskToAssign,
      executiveId: executiveId,
		}),
		processData: false,
    contentType: 'application/json',
		success: function ( resp ) {
			$('.tasks-list-container-'+riskToAssign).replaceWith($(resp).find('.tasks-list-container-'+riskToAssign))
			let actionContainerSuccess = $('.messageSuccessTaskCreate');

			$('.riskassessment-tasks' + riskToAssign).fadeOut(800);
			$('.riskassessment-tasks' + riskToAssign).fadeIn(800);

			actionContainerSuccess.find('a').attr('href', '#risk_row_'+riskToAssign)

			actionContainerSuccess.html($(resp).find('.task-create-success-notice'))
			actionContainerSuccess.removeClass('hidden');
		},
		error: function ( resp ) {
			$('.wpeo-loader').removeClass('wpeo-loader');
			window.scrollTo(0, 0);
			let response = JSON.parse(resp.responseText)

			let actionContainerError = $('.messageErrorTaskCreate');
			$('#risk_assessment_task_add'+riskToAssign).removeClass('modal-active')

			let textToShow = '';

			textToShow += actionContainerError.find('.valueForCreateTask1').val()
			textToShow += actionContainerError.find('.valueForCreateTask2').val()
			textToShow += ' : '
			textToShow += response.message

			actionContainerError.find('.notice-subtitle .text').text(textToShow);
			actionContainerError.removeClass('hidden');
		}
	});
};

/**
 * Action delete riskassessmenttask.
 *
 * @since   1.0.0
 * @version 9.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.deleteRiskAssessmentTask = function ( event ) {
	let token = window.saturne.toolbox.getToken()

	var riskId                      = $(this).closest('.wpeo-table.riskassessment-tasks').attr('value');
	let deletedRiskAssessmentTaskId = $(this).closest('.riskassessment-task-single-content').attr('value');
	let element                     = $(this).closest('.riskassessment-task-container-'+deletedRiskAssessmentTaskId);
	let textToShow                  = element.find('.labelForDelete').val();
	let actionContainerSuccess      = $('.messageSuccessTaskDelete');
	let actionContainerError        = $('.messageErrorTaskDelete');
	var r = confirm(textToShow);
	if (r == true) {

		let riskAssessmentTaskRef =  $('.riskassessment-task-container-'+deletedRiskAssessmentTaskId).attr('value');

		window.saturne.loader.display($('.riskassessment-task-container-'+deletedRiskAssessmentTaskId));

		$.ajax({
			url: document.URL + '&action=deleteRiskAssessmentTask&deletedRiskAssessmentTaskId=' + deletedRiskAssessmentTaskId + '&token=' + token,
			type: "POST",
			processData: false,
      contentType: 'application/json',
			success: function ( resp ) {
				$('.riskassessment-task-listing-wrapper-'+riskId).replaceWith($(resp).find('.riskassessment-task-listing-wrapper-'+riskId))
				$('.riskassessment-tasks' + riskId).fadeOut(800);
				$('.riskassessment-tasks' + riskId).fadeIn(800);
				let textToShow = '';
				textToShow += actionContainerSuccess.find('.valueForDeleteTask1').val()
				textToShow += riskAssessmentTaskRef
				textToShow += actionContainerSuccess.find('.valueForDeleteTask2').val()

				actionContainerSuccess.find('a').attr('href', '#risk_row_'+riskId)

				actionContainerSuccess.find('.notice-subtitle .text').text(textToShow)
				actionContainerSuccess.removeClass('hidden');
			},
			error: function ( resp ) {
				$('.wpeo-loader').removeClass('wpeo-loader');
				window.scrollTo(0, 0);
				let response = JSON.parse(resp.responseText)

				let textToShow = '';
				textToShow += actionContainerError.find('.valueForDeleteTask1').val()
				textToShow += riskAssessmentTaskRef
				textToShow += actionContainerError.find('.valueForDeleteTask2').val()
				textToShow += ' : '
				textToShow += response.message

				actionContainerError.find('.notice-subtitle .text').text(textToShow);
				actionContainerError.removeClass('hidden');
			}
		});

	} else {
		return false;
	}
};

/**
 * Action save riskassessmenttask.
 *
 * @since   1.0.0
 * @version 9.0.0
 *
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.saveRiskAssessmentTask = function ( event ) {
	let token = window.saturne.toolbox.getToken()

	let editedRiskAssessmentTaskId = $(this).attr('value');
	let elementRiskAssessmentTask  = $(this).closest('.modal-container');
	// In the risk list the edit modal sits in the row of its risk, with no .modal-risk above it
	var riskId                     = $(this).closest('.modal-risk').attr('value') || String($(this).closest('tr.risk-row').attr('id') || '').replace('risk_row_', '');
	let textToShow                 = '';

	let taskText = elementRiskAssessmentTask.find('.riskassessment-task-label' + editedRiskAssessmentTaskId).val()
	taskText     = window.digiriskdolibarr.risk.sanitizeBeforeRequest(taskText)

	let taskRef =  $('.riskassessment-task-single-'+editedRiskAssessmentTaskId+' .riskassessment-task-reference').attr('value');

	// Empty when the declared progress is not editable (calculated progress), the back office then leaves it untouched
	let taskProgress = elementRiskAssessmentTask.find('.riskassessment-task-declared-progress' + editedRiskAssessmentTaskId).val();
	if (taskProgress !== undefined && taskProgress !== '') {
		taskProgress = Math.min(100, Math.max(0, parseInt(taskProgress, 10)));
	} else {
		taskProgress = '';
	}
	// Progress the task had when the modal was drawn: reaching 100 % offers to assess the risk again
	let previousProgress = parseInt(elementRiskAssessmentTask.find('.riskassessment-task-declared-progress' + editedRiskAssessmentTaskId).prop('defaultValue'), 10);

	let dateStart = elementRiskAssessmentTask.find('#RiskassessmentTaskDateStartEdit' + editedRiskAssessmentTaskId).val();
	let hourStart = elementRiskAssessmentTask.find('#RiskassessmentTaskDateStartEdit' + editedRiskAssessmentTaskId + 'hour').val();
	let minStart  = elementRiskAssessmentTask.find('#RiskassessmentTaskDateStartEdit' + editedRiskAssessmentTaskId + 'min').val();
	let dateEnd   = elementRiskAssessmentTask.find('#RiskassessmentTaskDateEndEdit' + editedRiskAssessmentTaskId).val();
	let hourEnd   = elementRiskAssessmentTask.find('#RiskassessmentTaskDateEndEdit' + editedRiskAssessmentTaskId + 'hour').val();
	let minEnd    = elementRiskAssessmentTask.find('#RiskassessmentTaskDateEndEdit' + editedRiskAssessmentTaskId + 'min').val();
	let budget      = elementRiskAssessmentTask.find('.riskassessment-task-budget'  + editedRiskAssessmentTaskId).val()
	let executiveId = elementRiskAssessmentTask.find('.executiveSelectEdit').val();

	window.saturne.loader.display($(this));
	window.saturne.loader.display($('.riskassessment-task-single-'+ editedRiskAssessmentTaskId));

	$.ajax({
		url: document.URL + '&action=saveRiskAssessmentTask&token='+token,
		data: JSON.stringify({
			riskAssessmentTaskID: editedRiskAssessmentTaskId,
			tasktitle: taskText,
			dateStart: dateStart,
			hourStart: hourStart,
			minStart: minStart,
			dateEnd: dateEnd,
			hourEnd: hourEnd,
			minEnd: minEnd,
			budget: budget,
			taskProgress: taskProgress,
			executiveId: executiveId,
		}),
		type: "POST",
		processData: false,
    contentType: 'application/json',
		success: function ( resp ) {
			$('#risk_assessment_task_edit'+editedRiskAssessmentTaskId).removeClass('modal-active')
			$('.riskassessment-task-container-'+editedRiskAssessmentTaskId).replaceWith($(resp).find('.riskassessment-task-container-'+editedRiskAssessmentTaskId).first())
			$('#risk_assessment_task_edit'+editedRiskAssessmentTaskId+' .riskassessment-task-data .riskassessment-task-budget').replaceWith($(resp).find('.riskassessment-task-container-'+editedRiskAssessmentTaskId+' .riskassessment-task-budget').first());
			$('#risk_assessment_task_edit' + editedRiskAssessmentTaskId).replaceWith($(resp).find('#risk_assessment_task_edit' + editedRiskAssessmentTaskId));
      let actionContainerSuccess = $('.messageSuccessTaskEdit');
			$('.riskassessment-tasks' + riskId).fadeOut(800);
			$('.riskassessment-tasks' + riskId).fadeIn(800);
			textToShow += actionContainerSuccess.find('.valueForEditTask1').val()
			textToShow += taskRef
			textToShow += actionContainerSuccess.find('.valueForEditTask2').val()

			$('.wpeo-loader').removeClass('wpeo-loader')
			$('.loader-spin').remove()
			actionContainerSuccess.find('a').attr('href', '#risk_row_'+riskId)

			actionContainerSuccess.find('.notice-subtitle .text').text(textToShow)
			actionContainerSuccess.removeClass('hidden');

			if (taskProgress === 100 && previousProgress < 100) {
				window.digiriskdolibarr.riskassessmenttask.proposeReassessment(riskId);
			}
		},
		error: function ( resp ) {
			$('.wpeo-loader').removeClass('wpeo-loader');
			window.scrollTo(0, 0);
			let response = JSON.parse(resp.responseText)

			let actionContainerError = $('.messageErrorTaskEdit');
			$('#risk_assessment_task_edit'+editedRiskAssessmentTaskId).removeClass('modal-active')
			$('.wpeo-loader').removeClass('wpeo-loader')

			textToShow += actionContainerError.find('.valueForEditTask1').val()
			textToShow += taskRef
			textToShow += actionContainerError.find('.valueForEditTask2').val()
			textToShow += ' : '
			textToShow += response.message

			actionContainerError.find('.notice-subtitle .text').text(textToShow);
			actionContainerError.removeClass('hidden');
		}
	});
};

/**
 * Action create task timespent.
 *
 * @since   9.1.0
 * @version 9.1.0
 *
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.createRiskAssessmentTaskTimeSpent = function ( event ) {
	let token = window.saturne.toolbox.getToken()

	let taskID     = $(this).attr('value');
	let element    = $(this).closest('.riskassessment-task-edit-modal');
	let single     = element.find('.riskassessment-task-timespent-container');
	let riskId     = element.find('riskassessment-task-single').attr('value');
	let textToShow = '';
	let taskRef    = element.find('.riskassessment-task-reference').attr('value');
	let timespent  = $('.id-container').find('.riskassessment-total-task-timespent-'+taskID)

	let date     = single.find('#RiskassessmentTaskTimespentDate' + taskID).val();
	let hour     = single.find('#RiskassessmentTaskTimespentDate' + taskID + 'hour').val();
	let min      = single.find('#RiskassessmentTaskTimespentDate' + taskID + 'min').val();
	let comment  = single.find('.riskassessment-task-timespent-comment').val()
	comment      = window.digiriskdolibarr.risk.sanitizeBeforeRequest(comment)
	let duration = single.find('.riskassessment-task-timespent-duration').val()

	window.saturne.loader.display($(this));
	window.saturne.loader.display($('.riskassessment-task-single-'+ taskID));

	$.ajax({
		url: document.URL + '&action=addRiskAssessmentTaskTimeSpent&token='+token,
		type: "POST",
		data: JSON.stringify({
			taskID: taskID,
			date: date,
			hour: hour,
			min: min,
			comment: comment,
			duration: duration,
		}),
		processData: false,
    contentType: 'application/json',
		success: function ( resp ) {
			//element.html($(resp).find(single))
			let actionContainerSuccess = $('.messageSuccessTaskTimeSpentCreate'+ taskID);

			$('.riskassessment-tasks' + riskId).fadeOut(800);
			$('.riskassessment-tasks' + riskId).fadeIn(800);

			textToShow += actionContainerSuccess.find('.valueForCreateTaskTimeSpent1').val()
			textToShow += taskRef
			textToShow += actionContainerSuccess.find('.valueForCreateTaskTimeSpent2').val()

			$('.riskassessment-task-timespent-container').find('.riskassessment-task-timespent-list-'+taskID).replaceWith($(resp).find('.riskassessment-task-timespent-container').find('.riskassessment-task-timespent-list-'+taskID))
			$('.riskassessment-task-container-'+taskID).closest('.riskassessment-tasks').replaceWith($(resp).find('.riskassessment-task-container-'+taskID).closest('.riskassessment-tasks'))
			$('.loader-spin').remove();
			$('.wpeo-loader').removeClass('wpeo-loader')

			actionContainerSuccess.find('.notice-subtitle .text').text(textToShow)
			actionContainerSuccess.removeClass('hidden');
			timespent.html($(resp).find('.modal-content').find('.riskassessment-total-task-timespent-'+taskID).first())
		},
		error: function ( resp ) {
			$(this).closest('.risk-row-content-' + riskId).removeClass('wpeo-loader');
			let actionContainerError = $('.messageErrorTaskTimeSpentCreate'+ taskID);
			actionContainerError.html($(resp).find('.task-timespent-create-error-notice'))
			actionContainerError.removeClass('hidden');
		},
		complete: function () {
			$('#risk_assessment_task_edit'+taskID+'.wpeo-modal').addClass('modal-active')
		}
	});
};

/**
 * Action delete riskassessmenttasktimespent.
 *
 * @since   9.1.0
 * @version 9.1.0
 *
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.deleteRiskAssessmentTaskTimeSpent = function ( event ) {
	let token = window.saturne.toolbox.getToken()

	let taskID                               = $(this).closest('.riskassessment-task-timespent-list').attr('value');
	let timespentID                          = $(this).attr('value');
	let deletedRiskAssessmentTaskTimeSpentId = $(this).attr('value');

	let element     = $(this).closest('.riskassessment-task-timespent-'+timespentID);
	let textToShow  = element.find('.labelForDelete').val();
	let timespent   = $('.id-container').first().find('.riskassessment-total-task-timespent-'+taskID)

	var r = confirm(textToShow);
	if (r == true) {

		let riskAssessmentTaskRef =  $('.riskassessment-task-container-'+taskID).attr('value');

		window.saturne.loader.display($(this));

		$.ajax({
			url: document.URL + '&action=deleteRiskAssessmentTaskTimeSpent&deletedRiskAssessmentTaskTimeSpentId=' + deletedRiskAssessmentTaskTimeSpentId + '&token=' + token,
			type: "POST",
			processData: false,
      contentType: 'application/json',
			success: function ( resp ) {
				//$('.fichecenter.risklist').html($(resp).find('#searchFormListRisks'))
				let actionContainerSuccess = $('.messageSuccessTaskTimeSpentDelete'+ taskID);
				$('.riskassessment-task-timespent-' + timespentID).fadeOut(800);
				//$('.riskassessment-tasks' + riskId).fadeIn(800);
				let textToShow = '';
				textToShow += actionContainerSuccess.find('.valueForDeleteTaskTimeSpent1').val()
				textToShow += riskAssessmentTaskRef
				textToShow += actionContainerSuccess.find('.valueForDeleteTaskTimeSpent2').val()

				actionContainerSuccess.find('.notice-subtitle .text').text(textToShow)
				actionContainerSuccess.removeClass('hidden');
				timespent.html($(resp).find('.modal-content').find('.riskassessment-total-task-timespent-'+taskID).first())
			},
			error: function ( resp ) {
				let actionContainerError = $('.messageErrorTaskDeleteTimeSpent'+ taskID);

				let textToShow = '';
				textToShow += actionContainerError.find('.valueForDeleteTaskTimeSpent1').val()
				textToShow += riskAssessmentTaskRef
				textToShow += actionContainerError.find('.valueForDeleteTaskTimeSpent2').val()

				actionContainerError.find('.notice-subtitle .text').text(textToShow);
				actionContainerError.removeClass('hidden');
			}
		});

	} else {
		return false;
	}
};

/**
 * Action save riskassessmenttasktimespent.
 *
 * @since   9.1.0
 * @version 9.1.0
 *
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.saveRiskAssessmentTaskTimeSpent = function ( event ) {
	let token = window.saturne.toolbox.getToken()

	let currentElement                = $(this);
	let riskAssessmentTaskTimeSpentID = $(this).attr('value');

	let element    = $(this).closest('.riskassessment-task-timespent-edit-modal');
	let single     = element.find('.riskassessment-task-timespent-container');
	let taskID     = single.attr('value');
	let textToShow = '';
	let taskRef    = $('.riskassessment-task-container-'+taskID).attr('value');
	let timespent  = $('.id-container').first().find('.riskassessment-total-task-timespent-'+taskID)
	let date       = single.find('#RiskassessmentTaskTimespentDateEdit' + riskAssessmentTaskTimeSpentID).val();
	let hour       = single.find('#RiskassessmentTaskTimespentDateEdit' + riskAssessmentTaskTimeSpentID + 'hour').val();
	let min        = single.find('#RiskassessmentTaskTimespentDateEdit' + riskAssessmentTaskTimeSpentID + 'min').val();
	let comment    = single.find('.riskassessment-task-timespent-comment').val()
	comment        = window.digiriskdolibarr.risk.sanitizeBeforeRequest(comment)
	let duration   = single.find('.riskassessment-task-timespent-duration').val()

	window.saturne.loader.display($(this));
	window.saturne.loader.display($('.riskassessment-task-single-'+ taskID));

	$.ajax({
		url: document.URL + '&action=saveRiskAssessmentTaskTimeSpent&token='+token,
		data: JSON.stringify({
			riskAssessmentTaskTimeSpentID: riskAssessmentTaskTimeSpentID,
			taskID: taskID,
			date: date,
			hour: hour,
			min: min,
			comment: comment,
			duration: duration,
		}),
		type: "POST",
		processData: false,
    contentType: 'application/json',
		success: function ( resp ) {
			currentElement.closest('.modal-active').removeClass('modal-active')
			let actionContainerSuccess = $('.messageSuccessTaskTimeSpentEdit'+ taskID);
			$('.wpeo-loader').removeClass('wpeo-loader')

			textToShow += actionContainerSuccess.find('.valueForEditTaskTimeSpent1').val()
			textToShow += taskRef
			textToShow += actionContainerSuccess.find('.valueForEditTaskTimeSpent2').val()

			timespent.html($(resp).find('.modal-content').find('.riskassessment-total-task-timespent-'+taskID).first())
			$('.riskassessment-task-timespent-list-'+taskID).html($(resp).find('.riskassessment-task-timespent-list-'+taskID).children())
			//actionContainerSuccess.find('a').attr('href', '#risk_row_'+riskId)

			actionContainerSuccess.find('.notice-subtitle .text').text(textToShow)
			actionContainerSuccess.removeClass('hidden');
		},
		error: function ( resp ) {
			let actionContainerError = $('.messageSuccessTaskTimeSpentEdit'+ taskID);

			textToShow += actionContainerError.find('.valueForEditTaskTimeSpent1').val()
			textToShow += taskRef
			textToShow += actionContainerError.find('.valueForEditTaskTimeSpent2').val()

			actionContainerError.find('.notice-subtitle .text').text(textToShow);
			actionContainerError.removeClass('hidden');
		}
	});
};

/**
 * Action check task progress.
 *
 * @since   9.1.0
 * @version 9.1.0
 *
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.checkTaskProgress = function ( event ) {
	let token = window.saturne.toolbox.getToken()

	let elementRiskAssessmentTask = $(this).closest('.risk-row').find('.riskassessment-task-container');
	let RiskAssessmentTaskId = $(this).closest('.riskassessment-task-single-content').attr('value');
	let riskId = $(this).closest('.riskassessment-tasks').attr('value');
	let textToShow = '';

	let taskRef = elementRiskAssessmentTask.attr('value');

	let taskProgress = '';
	if (elementRiskAssessmentTask.find('.riskassessment-task-progress-checkbox'+RiskAssessmentTaskId).hasClass('progress-checkbox-check')) {
		taskProgress = 0;
		elementRiskAssessmentTask.find('.riskassessment-task-progress-checkbox'+RiskAssessmentTaskId).toggleClass('progress-checkbox-check').toggleClass('progress-checkbox-uncheck');
	} else if (elementRiskAssessmentTask.find('.riskassessment-task-progress-checkbox'+RiskAssessmentTaskId).hasClass('progress-checkbox-uncheck')) {
		taskProgress = 1;
		elementRiskAssessmentTask.find('.riskassessment-task-progress-checkbox'+RiskAssessmentTaskId).toggleClass('progress-checkbox-uncheck').toggleClass('progress-checkbox-check');
	}

	window.saturne.loader.display($('.riskassessment-task-single-'+ RiskAssessmentTaskId));

	let url = window.location.href.replace(/#.*/, "");

	$.ajax({
		url: url + '&action=checkTaskProgress&token='+token,
		data: JSON.stringify({
			riskAssessmentTaskID: RiskAssessmentTaskId,
			taskProgress: taskProgress,
		}),
		type: "POST",
		processData: false,
    contentType: 'application/json',
		success: function ( resp ) {
			$('.fichecenter.risklist').html($(resp).find('#searchFormListRisks'))
			let actionContainerSuccess = $('.messageSuccessTaskEdit');
			$('.riskassessment-tasks' + riskId).fadeOut(800);
			$('.riskassessment-tasks' + riskId).fadeIn(800);
			textToShow += actionContainerSuccess.find('.valueForEditTask1').val()
			textToShow += taskRef
			textToShow += actionContainerSuccess.find('.valueForEditTask2').val()

			actionContainerSuccess.find('.notice-subtitle .text').text(textToShow)
			actionContainerSuccess.removeClass('hidden');

			// Checked: the task is now done
			if (taskProgress === 1) {
				window.digiriskdolibarr.riskassessmenttask.proposeReassessment(riskId);
			}
		},
		error: function ( resp ) {
			let actionContainerError = $('.messageErrorTaskEdit');

			textToShow += actionContainerError.find('.valueForEditTask1').val()
			textToShow += taskRef
			textToShow += actionContainerError.find('.valueForEditTask2').val()

			actionContainerError.find('.notice-subtitle .text').text(textToShow);
			actionContainerError.removeClass('hidden');
		}
	});
};

/**
 * Select riskAssessmentTask TimeSpent date hour.
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  elementParent --- Parent element
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.selectRiskassessmentTaskTimespentDateHour = function( event ) {
	$(this).closest('.nowraponall').find('.select-riskassessmenttask-timespent-datehour').remove();
	$(this).before('<input class="select-riskassessmenttask-timespent-datehour" type="hidden" id="RiskassessmentTaskTimespentDatehour" name="RiskassessmentTaskTimespentDatehour" value='+$(this).val()+'>')
};

/**
 * Select riskAssessmentTask TimeSpent date min.
 *
 * @since   1.0.0
 * @version 1.0.0
 *
 * @param  elementParent --- Parent element
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.selectRiskassessmentTaskTimespentDateMin = function( event ) {
	$(this).closest('.nowraponall').find('.select-riskassessmenttask-timespent-datemin').remove();
	$(this).before('<input class="select-riskassessmenttask-timespent-datemin" type="hidden" id="RiskassessmentTaskTimespentDatemin" name="RiskassessmentTaskTimespentDatemin" value='+$(this).val()+'>')
};

/**
 * Show what is left of the characters of a task label under its box (#6109), as under the comment of an
 * assessment. The box stops at its maxlength: the count turns orange in the last fifth, red once it is full.
 *
 * @since   23.15.0
 * @version 23.15.0
 *
 * @param  {InputEvent} event Input in the label of the task add modal
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.countRiskAssessmentTaskLabel = function( event ) {
	let maxLength = this.maxLength;
	if (maxLength < 0) {
		return;
	}

	let remainingChars = Math.max(maxLength - this.value.length, 0);
	$(this).siblings('.riskassessment-task-label-counter').find('.char-counter')
		.text(remainingChars)
		.toggleClass('text-warning', remainingChars > 0 && remainingChars < maxLength * 0.2)
		.toggleClass('char-counter-full', remainingChars === 0);
};

/**
 * Redirect on shared task config
 *
 * @since   9.8.2
 * @version 9.8.2
 *
 * @param  {MouseEvent} event [description]
 * @return {void}
 */
window.digiriskdolibarr.riskassessmenttask.redirectOnSharedTaskConfig = function( event ) {
	let url = $('.riskassessment-tasks').find('input[name="sharedTaskTooltipUrl"]').val();
	window.open(location.origin + url, '_blank');
};
