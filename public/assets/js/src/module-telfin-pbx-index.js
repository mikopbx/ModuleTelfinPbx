/*
 * MikoPBX - free phone system for small business
 * Copyright © 2017-2026 Alexey Portnov and Nikolay Beketov
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */
const idUrl = 'module-telfin-pbx';
const idForm = 'module-telfin-pbx-form';
const className = 'ModuleTelfinPbx';

/* global globalRootUrl, globalTranslate, Form, Config */
const ModuleTelfinPbx = {
	$formObj: $('#' + idForm),
	$checkBoxes: $('#' + idForm + ' .ui.checkbox'),
	$dropDowns: $('#' + idForm + ' .ui.dropdown'),
	$moduleStatus: $('#status'),

	/**
	 * Правила валидации формы (Semantic UI).
	 */
	validateRules: {
		appId: {
			identifier: 'appId',
			rules: [
				{
					type: 'empty',
					prompt: globalTranslate.module_telfin_pbxValidateValueIsEmpty,
				},
			],
		},
		appSecret: {
			identifier: 'appSecret',
			rules: [
				{
					type: 'empty',
					prompt: globalTranslate.module_telfin_pbxValidateValueIsEmpty,
				},
			],
		},
		initialDays: {
			identifier: 'initialDays',
			optional: true,
			rules: [
				{
					type: 'integer[1..3650]',
					prompt: globalTranslate.module_telfin_pbxValidateInitialDays,
				},
			],
		},
		gap: {
			identifier: 'gap',
			rules: [
				{
					type: 'integer[-12..12]',
					prompt: globalTranslate.module_telfin_pbxValidateGap,
				},
			],
		},
	},

	/**
	 * Инициализация страницы.
	 */
	initialize() {
		ModuleTelfinPbx.$checkBoxes.checkbox();
		ModuleTelfinPbx.$dropDowns.dropdown();
		ModuleTelfinPbx.initializeForm();
	},

	/**
	 * Отправка команды на перезапуск воркеров модуля после сохранения настроек.
	 */
	applyConfigurationChanges() {
		ModuleTelfinPbx.changeStatus('Updating');
		$.api({
			url: `${Config.pbxUrl}/pbxcore/api/modules/${className}/reload`,
			on: 'now',
			successTest(response) {
				return Object.keys(response).length > 0 && response.result === true;
			},
			onSuccess() {
				ModuleTelfinPbx.changeStatus('Connected');
			},
			onFailure() {
				ModuleTelfinPbx.changeStatus('Disconnected');
			},
		});
	},

	/**
	 * Дополняет данные формы перед отправкой.
	 */
	cbBeforeSendForm(settings) {
		const result = settings;
		result.data = ModuleTelfinPbx.$formObj.form('get values');
		return result;
	},

	/**
	 * Действия после сохранения формы.
	 */
	cbAfterSendForm() {
		ModuleTelfinPbx.applyConfigurationChanges();
	},

	/**
	 * Инициализация параметров формы.
	 */
	initializeForm() {
		Form.$formObj = ModuleTelfinPbx.$formObj;
		Form.url = `${globalRootUrl}${idUrl}/save`;
		Form.validateRules = ModuleTelfinPbx.validateRules;
		Form.cbBeforeSendForm = ModuleTelfinPbx.cbBeforeSendForm;
		Form.cbAfterSendForm = ModuleTelfinPbx.cbAfterSendForm;
		Form.initialize();
	},

	/**
	 * Обновляет индикатор состояния модуля.
	 */
	changeStatus(status) {
		switch (status) {
			case 'Connected':
				ModuleTelfinPbx.$moduleStatus
					.removeClass('grey').removeClass('red').addClass('green');
				ModuleTelfinPbx.$moduleStatus.html(globalTranslate.module_telfin_pbxConnected);
				break;
			case 'Updating':
				ModuleTelfinPbx.$moduleStatus
					.removeClass('green').removeClass('red').addClass('grey');
				ModuleTelfinPbx.$moduleStatus
					.html(`<i class="spinner loading icon"></i>${globalTranslate.module_telfin_pbxUpdateStatus}`);
				break;
			default:
				ModuleTelfinPbx.$moduleStatus
					.removeClass('green').removeClass('red').addClass('grey');
				ModuleTelfinPbx.$moduleStatus.html(globalTranslate.module_telfin_pbxDisconnected);
				break;
		}
	},
};

$(document).ready(() => {
	ModuleTelfinPbx.initialize();
});
