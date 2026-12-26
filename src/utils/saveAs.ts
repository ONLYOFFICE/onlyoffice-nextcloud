/*
 * Copyright (C) Ascensio System SIA, 2009-2026
 *
 * This program is a free software product. You can redistribute it and/or
 * modify it under the terms of the GNU Affero General Public License (AGPL)
 * version 3 as published by the Free Software Foundation, together with the
 * additional terms provided in the LICENSE file.
 *
 * This program is distributed WITHOUT ANY WARRANTY; without even the implied
 * warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. For
 * details, see the GNU AGPL at: https://www.gnu.org/licenses/agpl-3.0.html
 *
 * You can contact Ascensio System SIA by email at info@onlyoffice.com
 * or by postal mail at 20A-6 Ernesta Birznieka-Upisha Street, Riga,
 * LV-1050, Latvia, European Union.
 *
 * The interactive user interfaces in modified versions of the Program
 * are required to display Appropriate Legal Notices in accordance with
 * Section 5 of the GNU AGPL version 3.
 *
 * No trademark rights are granted under this License.
 *
 * All non-code elements of the Product, including illustrations,
 * icon sets, and technical writing content, are licensed under the
 * Creative Commons Attribution-ShareAlike 4.0 International License:
 * https://creativecommons.org/licenses/by-sa/4.0/legalcode
 *
 * This license applies only to such non-code elements and does not
 * modify or replace the licensing terms applicable to the Program's
 * source code, which remains licensed under the GNU Affero General
 * Public License v3.
 *
 * SPDX-License-Identifier: AGPL-3.0-only
 */

import type { INode } from '@nextcloud/files'

import { getDialogBuilder, getFilePickerBuilder } from '@nextcloud/dialogs'
import { FileType } from '@nextcloud/files'
import { t } from '@nextcloud/l10n'
import { getFileExtension } from './files.ts'

export const CONFLICT_OVERWRITE = 'overwrite'
export const CONFLICT_KEEP_BOTH = 'keepBoth'

export interface SaveAsData {
	/** file name proposed by the editor */
	name: string
	/** folder path of the edited document */
	dir?: string
	/** id of the edited document */
	fileId?: string
}

export interface SaveAsTarget {
	dir: string
	name: string
	/** the user asked to name the file instead of taking the proposed name */
	rename?: boolean
}

/**
 * Ask the user for the location to save the file to.
 * Existing files are listed as well, picking one of the same type means saving over it.
 * The edited document itself can not be picked.
 *
 * @param data what the editor wants to save
 * @param data.name file name proposed by the editor
 * @param data.dir folder path to open the picker at
 * @param data.fileId id of the edited document
 * @return the picked target, or null if the picker was closed
 */
export function pickSaveAsTarget({ name, dir, fileId }: SaveAsData): Promise<SaveAsTarget | null> {
	const extension = getFileExtension(name)

	const target = (nodes: INode[]): SaveAsTarget | null => {
		const node = nodes[0]
		if (!node) {
			return null
		}

		return node.type === FileType.Folder
			? { dir: node.path, name }
			: { dir: node.dirname, name: node.basename }
	}

	return new Promise((resolve) => {
		const builder = getFilePickerBuilder(t('onlyoffice', 'Save as'))
			.allowDirectories()
			.setCanPick((node: INode) => node.type === FileType.Folder
				|| (getFileExtension(node.basename) === extension && node.id !== fileId))
			.addButton({
				label: t('onlyoffice', 'Change name'),
				callback: (nodes: INode[]) => {
					const picked = target(nodes)
					resolve(picked && { ...picked, rename: true })
				},
				variant: 'secondary',
			})
			.addButton({
				label: t('onlyoffice', 'Save'),
				callback: (nodes: INode[]) => resolve(target(nodes)),
				variant: 'primary',
			})

		if (dir) {
			builder.startAt(dir)
		}

		builder.build().pickNodes().catch(() => resolve(null))
	})
}

/**
 * Ask the user what to do with the file already existing in the selected folder
 *
 * @param name name of the existing file
 * @param overwritable whether the user can choose to overwrite it
 * @return the picked resolution, or null if the dialog was dismissed
 */
export function askConflictResolution(name: string, overwritable: boolean): Promise<string | null> {
	return new Promise((resolve) => {
		const builder = getDialogBuilder(t('onlyoffice', 'File already exists'))
			.setText(overwritable
				? t('onlyoffice', 'The file "{name}" already exists in the selected folder.', { name }, undefined, { escape: false, sanitize: false })
				: t('onlyoffice', 'The file "{name}" already exists in the selected folder and can not be overwritten.', { name }, undefined, { escape: false, sanitize: false }))
			.setSeverity('warning')
			.addButton({
				label: t('core', 'Cancel'),
				callback: () => resolve(null),
			})
			.addButton({
				label: t('onlyoffice', 'Keep both'),
				callback: () => resolve(CONFLICT_KEEP_BOTH),
			})

		if (overwritable) {
			builder.addButton({
				label: t('onlyoffice', 'Overwrite'),
				callback: () => resolve(CONFLICT_OVERWRITE),
				variant: 'primary',
			})
		}

		builder.build().show().catch(() => resolve(null))
	})
}
