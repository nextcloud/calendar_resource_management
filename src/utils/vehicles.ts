/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { translate as t } from '@nextcloud/l10n'

/**
 * Types a vehicle can have. `id` is the value stored and published to calendar
 * clients, so it is not translated.
 */
export const VEHICLE_TYPES: Array<{
	id: string
	label: () => string
}> = [
	{
		id: 'bicycle',
		label: () => t('calendar_resource_management', 'Bicycle'),
	},
	{
		id: 'scooter',
		label: () => t('calendar_resource_management', 'Motor scooter'),
	},
	{
		id: 'motorbike',
		label: () => t('calendar_resource_management', 'Motorbike'),
	},
	{
		id: 'car',
		label: () => t('calendar_resource_management', 'Car'),
	},
	{
		id: 'plane',
		// TRANSLATORS An aircraft
		label: () => t('calendar_resource_management', 'Plane'),
	},
	{
		id: 'helicopter',
		label: () => t('calendar_resource_management', 'Helicopter'),
	},
	{
		id: 'other',
		// TRANSLATORS A type of vehicle that is none of the listed ones
		label: () => t('calendar_resource_management', 'Other'),
	},
]

/**
 * Translated name of a vehicle type.
 *
 * @param id The stored vehicle type
 * @return The translated name, or the stored value if the type is unknown
 */
export function vehicleTypeLabel(id: string): string {
	return VEHICLE_TYPES.find((type) => type.id === id)?.label() ?? id
}

/**
 * Types offered in the vehicle dialog: the predefined ones, followed by the
 * custom ones that existing vehicles already use.
 *
 * @param usedTypes Types of the existing vehicles
 * @return Options with the stored value as `id` and the displayed name as `label`
 */
export function vehicleTypeOptions(usedTypes: string[]): Array<{ id: string, label: string }> {
	const predefined = VEHICLE_TYPES.map((type) => type.id)
	const custom = [...new Set(usedTypes)]
		.filter((type) => type !== '' && !predefined.includes(type))
		.sort((a, b) => a.localeCompare(b))
	return [...predefined, ...custom].map((id) => ({ id, label: vehicleTypeLabel(id) }))
}
