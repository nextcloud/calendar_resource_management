<!--
SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { EntityType, GroupOption } from '../../types/types.ts'

import { translate as t } from '@nextcloud/l10n'
import { computed, ref, watch } from 'vue'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import EntityDialog from './EntityDialog.vue'
import { fetchGroups, fetchRestrictions, updateRestrictions } from '../../services/adminService.ts'

const open = defineModel<boolean>('open', { required: true })
const props = defineProps<{
	entityType: EntityType
	entry: { id: number, name: string } | null
}>()

const groups = ref<GroupOption[]>([])
const selectedGroups = ref<GroupOption[]>([])
const restricted = ref(false)
const loading = ref(false)
const saving = ref(false)
const loaded = ref(false)
const error = ref('')
const title = computed(() => t('calendar_resource_management', 'Permissions: {name}', { name: props.entry?.name ?? '' }, { escape: false, sanitize: false }))

// Counts the loads, to ignore responses for an entry that is no longer shown
let currentLoad = 0

watch(open, (isOpen) => {
	if (isOpen) {
		void load()
	}
}, { immediate: true })

/**
 * Load the current restrictions of the entry and the groups to choose from.
 */
async function load(): Promise<void> {
	const entry = props.entry
	if (!entry) {
		return
	}
	const thisLoad = ++currentLoad
	loading.value = true
	loaded.value = false
	error.value = ''
	restricted.value = false
	selectedGroups.value = []
	try {
		const [available, state] = await Promise.all([fetchGroups(), fetchRestrictions(props.entityType, entry.id)])
		if (thisLoad !== currentLoad) {
			return
		}
		groups.value = available
		restricted.value = state.restricted
		selectedGroups.value = state.groupIds.map((id) => available.find((group) => group.id === id) ?? { id, label: id })
		loaded.value = true
	} catch {
		if (thisLoad === currentLoad) {
			error.value = t('calendar_resource_management', 'Could not load restrictions')
		}
	} finally {
		if (thisLoad === currentLoad) {
			loading.value = false
		}
	}
}

/**
 * Load the groups matching the search term.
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
 * Save the restrictions and close the dialog.
 */
async function save(): Promise<void> {
	if (!props.entry) {
		return
	}
	saving.value = true
	error.value = ''
	try {
		await updateRestrictions(props.entityType, props.entry.id, {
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
	<!-- Saving is only possible after loading, so existing restrictions are not overwritten -->
	<EntityDialog
		v-model:open="open"
		:canSubmit="loaded"
		:loading="loading || saving"
		:name="title"
		@submit="save">
		<template v-if="loaded">
			<NcCheckboxRadioSwitch v-model="restricted" type="switch">
				{{ t('calendar_resource_management', 'Enable group restrictions') }}
			</NcCheckboxRadioSwitch>
			<NcSelect
				v-model="selectedGroups"
				:inputLabel="t('calendar_resource_management', 'Allowed groups')"
				:options="groups"
				label="label"
				keepOpen
				multiple
				@search="searchGroups" />
			<p>{{ t('calendar_resource_management', 'When restrictions are enabled, only members of the selected groups can book this entry.') }}</p>
		</template>
		<p v-if="error" role="alert">
			{{ error }}
		</p>
	</EntityDialog>
</template>
