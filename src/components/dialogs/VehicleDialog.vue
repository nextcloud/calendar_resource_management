<!--
SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Building, NewVehicle, SelectOption, User, Vehicle } from '../../types/types.ts'

import { translate as t } from '@nextcloud/l10n'
import { computed, ref, watch } from 'vue'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcSelectUsers from '@nextcloud/vue/components/NcSelectUsers'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import EntityDialog from './EntityDialog.vue'
import { fetchUsers } from '../../services/adminService.ts'
import { optionId, selectOptions } from '../../utils/entities.ts'
import { vehicleTypeLabel, vehicleTypeOptions } from '../../utils/vehicles.ts'

const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{
	vehicle: Vehicle | null
	buildings: Building[]
	vehicles: Vehicle[]
	loading?: boolean
}>()
const emit = defineEmits<{
	submit: [vehicle: NewVehicle]
}>()

const name = ref('')
const email = ref('')
const vehicleMake = ref('')
const vehicleModel = ref('')
const vehicleType = ref('')
const isElectric = ref(false)
const range = ref('')
const seatingCapacity = ref('')
const building = ref<SelectOption | null>(null)
const contactPerson = ref<User | undefined>()
const users = ref<User[]>([])
const loadingUsers = ref(false)

// Text in the type field that has not been picked from the list yet
const typedVehicleType = ref('')

const typeOptions = computed(() => vehicleTypeOptions(props.vehicles.map((vehicle) => vehicle.vehicleType ?? '')))
const selectedType = computed({
	get: () => vehicleType.value === ''
		? null
		: { id: vehicleType.value, label: vehicleTypeLabel(vehicleType.value) },
	set: (option: { id: string } | null) => {
		vehicleType.value = option?.id ?? ''
	},
})
const typeTooLong = computed(() => vehicleType.value.trim().length > 255)
const buildingOptions = computed(() => selectOptions(props.buildings))
const canSubmit = computed(() => name.value.trim() !== ''
	&& email.value.trim() !== ''
	&& vehicleMake.value.trim() !== ''
	&& vehicleModel.value.trim() !== ''
	&& vehicleType.value.trim() !== ''
	&& !typeTooLong.value
	&& optionId(building.value) !== null
	&& [range.value, seatingCapacity.value].every((value) => value === ''
		|| (Number.isInteger(Number(value)) && Number(value) >= 0 && Number(value) <= 2147483647)))

/**
 * Turn typed text into a type option. Text naming a known type selects that
 * type, so its stored value is used instead of the translated name.
 *
 * @param text The typed text
 */
function createTypeOption(text: string): { id: string, label: string } {
	const value = text.trim()
	const search = value.toLocaleLowerCase()
	const known = typeOptions.value.find((option) => [option.id, option.label]
		.some((name) => name.toLocaleLowerCase() === search))
	return known ?? { id: value, label: value }
}

/**
 * Keep typed text when the type field loses focus, for example by clicking
 * on "Save" without pressing Enter first.
 *
 * @return Always true, to clear the search text afterwards
 */
function keepTypedType(): boolean {
	if (typedVehicleType.value.trim() !== '') {
		vehicleType.value = createTypeOption(typedVehicleType.value).id
	}
	return true
}

/**
 * Load the accounts to pick the contact person from. The endpoint limits the
 * result, so filtering happens server side instead of in the dropdown.
 *
 * @param search Filter for the display name
 */
async function searchUsers(search = ''): Promise<void> {
	loadingUsers.value = true
	try {
		users.value = await fetchUsers(search)
	} catch {
		// Without accounts the dropdown stays empty, there is nothing to pick
		users.value = []
	} finally {
		loadingUsers.value = false
	}
}

/**
 * Fill the form with the vehicle to edit, or with defaults for a new vehicle.
 */
async function fillForm(): Promise<void> {
	const vehicle = props.vehicle
	typedVehicleType.value = ''
	name.value = vehicle?.name ?? ''
	email.value = vehicle?.email ?? ''
	vehicleMake.value = vehicle?.vehicleMake ?? ''
	vehicleModel.value = vehicle?.vehicleModel ?? ''
	vehicleType.value = vehicle?.vehicleType ?? 'car'
	isElectric.value = vehicle?.isElectric ?? false
	range.value = vehicle?.range?.toString() ?? ''
	seatingCapacity.value = vehicle?.seatingCapacity?.toString() ?? ''
	building.value = buildingOptions.value.find((option) => option.id === vehicle?.buildingId) ?? null
	contactPerson.value = undefined

	await searchUsers()
	if (props.vehicle !== vehicle) {
		return
	}

	const contactPersonUserId = vehicle?.contactPersonUserId
	if (contactPersonUserId) {
		// The listing only knows the account id, so it stands in for an account outside the first search page
		contactPerson.value = users.value.find((user) => user.id === contactPersonUserId)
			?? { id: contactPersonUserId, displayName: contactPersonUserId }
	}
}

watch(open, (isOpen) => {
	if (isOpen) {
		fillForm()
	}
}, { immediate: true })

/**
 *
 */
function submit(): void {
	emit('submit', {
		name: name.value.trim(),
		email: email.value.trim(),
		buildingId: optionId(building.value),
		vehicleType: vehicleType.value.trim(),
		vehicleMake: vehicleMake.value.trim(),
		vehicleModel: vehicleModel.value.trim(),
		contactPersonUserId: optionId(contactPerson.value) ?? '',
		isElectric: isElectric.value,
		range: range.value === '' ? null : Number(range.value),
		seatingCapacity: seatingCapacity.value === '' ? null : Number(seatingCapacity.value),
	})
}
</script>

<template>
	<EntityDialog
		v-model:open="open"
		:canSubmit="canSubmit"
		:loading="loading"
		:name="vehicle ? t('calendar_resource_management', 'Edit vehicle') : t('calendar_resource_management', 'Add vehicle')"
		size="normal"
		@submit="submit">
		<NcTextField
			v-model="name"
			:label="t('calendar_resource_management', 'Vehicle name')"
			required />

		<NcTextField
			v-model="email"
			:label="t('calendar_resource_management', 'Email')"
			required
			type="email" />

		<!-- TRANSLATORS The manufacturer of a vehicle, e.g. Volkswagen -->
		<NcTextField
			v-model="vehicleMake"
			:label="t('calendar_resource_management', 'Make')"
			required />

		<!-- TRANSLATORS The product name of a vehicle, e.g. Golf -->
		<NcTextField
			v-model="vehicleModel"
			:label="t('calendar_resource_management', 'Model')"
			required />

		<NcSelect
			v-model="selectedType"
			:clearSearchOnBlur="keepTypedType"
			:createOption="createTypeOption"
			:inputLabel="t('calendar_resource_management', 'Vehicle type')"
			:options="typeOptions"
			:placeholder="t('calendar_resource_management', 'e.g. car, van, bicycle')"
			taggable
			@search="typedVehicleType = $event" />
		<p v-if="typeTooLong" role="alert">
			{{ t('calendar_resource_management', 'Vehicle type must not exceed 255 characters') }}
		</p>

		<NcSelect
			v-model="building"
			:inputLabel="t('calendar_resource_management', 'Building')"
			:options="buildingOptions"
			:placeholder="t('calendar_resource_management', 'Select a building')" />

		<NcSelectUsers
			v-model="contactPerson"
			:inputLabel="t('calendar_resource_management', 'Contact person')"
			:loading="loadingUsers"
			:options="users"
			:placeholder="t('calendar_resource_management', 'Search for an account')"
			@search="searchUsers" />

		<NcCheckboxRadioSwitch v-model="isElectric" type="switch">
			{{ t('calendar_resource_management', 'Electric vehicle') }}
		</NcCheckboxRadioSwitch>

		<!-- TRANSLATORS The distance a vehicle can travel with a full tank or battery -->
		<NcTextField
			v-model="range"
			:label="t('calendar_resource_management', 'Range')"
			min="0"
			max="2147483647"
			step="1"
			type="number" />

		<NcTextField
			v-model="seatingCapacity"
			:label="t('calendar_resource_management', 'Seating capacity')"
			min="0"
			max="2147483647"
			step="1"
			type="number" />
	</EntityDialog>
</template>
