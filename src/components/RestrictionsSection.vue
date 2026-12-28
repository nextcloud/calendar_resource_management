<!--
SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->
<script setup lang="ts">
import type { GroupOption, Resource, Room, Vehicle } from '../types/types.ts'

import { translate as t } from '@nextcloud/l10n'
import { computed, ref } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import { fetchGroups, fetchRestrictions, updateRestrictions } from '../services/adminService.ts'

type EntityType = 'resource' | 'room' | 'vehicle'
interface Entry { id: number, name: string, type: EntityType }
const props = defineProps<{ resources: Resource[], rooms: Room[], vehicles: Vehicle[] }>()
const entries = computed<Entry[]>(() => [
	...props.resources.map((e) => ({ id: e.id, name: e.name, type: 'resource' as const })),
	...props.rooms.map((e) => ({ id: e.id, name: e.name, type: 'room' as const })),
	...props.vehicles.map((e) => ({ id: e.id, name: e.name, type: 'vehicle' as const })),
].sort((a, b) => a.name.localeCompare(b.name)))
const open = ref(false)
const selected = ref<Entry | null>(null)
const groups = ref<GroupOption[]>([])
const selectedGroups = ref<GroupOption[]>([])
const restricted = ref(false)
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const entityLabel = computed(() => selected.value?.name ?? '')

/**
 * Load the groups to choose from.
 *
 * @param search Filter for the group name
 */
async function searchGroups(search = ''): Promise<void> {
	try {
		groups.value = await fetchGroups(search)
	} catch {
		groups.value = []
	}
}

/**
 * Open the dialog and load the restrictions of the given entry.
 *
 * @param entry The resource, room or vehicle to edit
 */
async function edit(entry: Entry): Promise<void> {
	selected.value = entry
	open.value = true
	loading.value = true
	error.value = ''
	try {
		const [available, state] = await Promise.all([fetchGroups(), fetchRestrictions(entry.type, entry.id)])
		groups.value = available
		restricted.value = state.restricted
		selectedGroups.value = state.groupIds.map((id) => available.find((group) => group.id === id) ?? { id, label: id })
	} catch {
		error.value = t('calendar_resource_management', 'Could not load restrictions')
	} finally {
		loading.value = false
	}
}

/**
 * Save the restrictions of the selected entry.
 */
async function save(): Promise<void> {
	if (!selected.value) {
		return
	}
	saving.value = true
	error.value = ''
	try {
		await updateRestrictions(selected.value.type, selected.value.id, {
			restricted: restricted.value,
			groupIds: selectedGroups.value.map((group) => group.id),
		})
		open.value = false
	} catch {
		error.value = t('calendar_resource_management', 'Could not save restrictions')
	} finally {
		saving.value = false
	}
}
</script>

<template>
	<section class="crm-restrictions">
		<h2>{{ t('calendar_resource_management', 'Resource restrictions') }}</h2>
		<p>{{ t('calendar_resource_management', 'Limit the availability of resources, rooms and vehicles to selected groups.') }}</p>
		<p v-if="entries.length === 0">
			{{ t('calendar_resource_management', 'No resources, rooms or vehicles available.') }}
		</p>
		<table v-else class="crm-table">
			<thead><tr><th>{{ t('calendar_resource_management', 'Name') }}</th><th>{{ t('calendar_resource_management', 'Type') }}</th><th>{{ t('calendar_resource_management', 'Actions') }}</th></tr></thead>
			<tbody>
				<tr v-for="entry in entries" :key="`${entry.type}-${entry.id}`">
					<td>{{ entry.name }}</td><td>{{ t('calendar_resource_management', entry.type === 'resource' ? 'Resource' : entry.type === 'room' ? 'Room' : 'Vehicle') }}</td>
					<td>
						<NcButton @click="edit(entry)">
							{{ t('calendar_resource_management', 'Manage restrictions') }}
						</NcButton>
					</td>
				</tr>
			</tbody>
		</table>
		<NcDialog v-model:open="open" :name="t('calendar_resource_management', 'Restrictions: {name}', { name: entityLabel })" @submit="save">
			<p v-if="loading">
				{{ t('calendar_resource_management', 'Loading…') }}
			</p>
			<template v-else>
				<NcCheckboxRadioSwitch v-model="restricted" type="switch">
					{{ t('calendar_resource_management', 'Enable group restrictions') }}
				</NcCheckboxRadioSwitch>
				<label>{{ t('calendar_resource_management', 'Allowed groups') }}</label>
				<NcSelect
					v-model="selectedGroups"
					:options="groups"
					label="label"
					:multiple="true"
					keepOpen
					@search="searchGroups" />
				<p>{{ t('calendar_resource_management', 'When restrictions are enabled, only members of the selected groups can book this entry.') }}</p>
			</template>
			<p v-if="error" role="alert">
				{{ error }}
			</p>
			<template #actions>
				<NcButton @click="open = false">
					{{ t('calendar_resource_management', 'Cancel') }}
				</NcButton>
				<NcButton variant="primary" :disabled="loading || saving" @click="save">
					{{ t('calendar_resource_management', 'Save') }}
				</NcButton>
			</template>
		</NcDialog>
	</section>
</template>
