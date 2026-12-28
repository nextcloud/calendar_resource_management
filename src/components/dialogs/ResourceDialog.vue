<!--
SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
SPDX-License-Identifier: AGPL-3.0-or-later
-->

<script setup lang="ts">
import type { Building, NewResource, Resource, SelectOption, User } from '../../types/types.ts'

import { translate as t } from '@nextcloud/l10n'
import { computed, ref, watch } from 'vue'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcSelectUsers from '@nextcloud/vue/components/NcSelectUsers'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import EntityDialog from './EntityDialog.vue'
import { fetchUsers } from '../../services/adminService.ts'
import { DEFAULT_TYPE, optionId, selectOptions } from '../../utils/entities.ts'

const open = defineModel<boolean>('open', { required: true })

const props = defineProps<{
	/** The resource to edit, or null to create a new one */
	resource: Resource | null
	buildings: Building[]
	loading?: boolean
}>()

const emit = defineEmits<{
	submit: [resource: NewResource]
}>()

const name = ref('')
const email = ref('')
const resourceType = ref(DEFAULT_TYPE)
const building = ref<SelectOption | null>(null)
const contactPerson = ref<User | undefined>()
const users = ref<User[]>([])
const loadingUsers = ref(false)

const buildingOptions = computed(() => selectOptions(props.buildings))

const canSubmit = computed(() => name.value.trim() !== '' && email.value.trim() !== '' && optionId(building.value) !== null)

watch(open, (isOpen) => {
	if (isOpen) {
		name.value = props.resource?.name ?? ''
		email.value = props.resource?.email ?? ''
		resourceType.value = props.resource?.resourceType ?? DEFAULT_TYPE
		building.value = buildingOptions.value.find((option) => option.id === props.resource?.buildingId) ?? null
		contactPerson.value = undefined
		void searchUsers().then(() => {
			const userId = props.resource?.contactPersonUserId
			if (userId) {
				contactPerson.value = users.value.find((user) => user.id === userId)
					?? { id: userId, displayName: userId }
			}
		})
	}
}, { immediate: true })

/**
 * Load the accounts to pick the contact person from.
 *
 * @param search Filter for the display name
 */
async function searchUsers(search = ''): Promise<void> {
	loadingUsers.value = true
	try {
		users.value = await fetchUsers(search)
	} catch {
		users.value = []
	} finally {
		loadingUsers.value = false
	}
}

/**
 * Hand the entered resource over to the parent.
 */
function submit(): void {
	emit('submit', {
		name: name.value.trim(),
		email: email.value.trim(),
		resourceType: resourceType.value.trim(),
		contactPersonUserId: contactPerson.value?.id ?? '',
		buildingId: optionId(building.value),
	})
}
</script>

<template>
	<EntityDialog
		v-model:open="open"
		:canSubmit="canSubmit"
		:loading="loading"
		:name="resource ? t('calendar_resource_management', 'Edit resource') : t('calendar_resource_management', 'Add resource')"
		@submit="submit">
		<NcTextField
			v-model="name"
			:label="t('calendar_resource_management', 'Resource name')"
			:placeholder="t('calendar_resource_management', 'Required')"
			required />

		<NcTextField
			v-model="email"
			:label="t('calendar_resource_management', 'Email')"
			:placeholder="t('calendar_resource_management', 'Required')"
			required
			type="email" />

		<NcTextField
			v-model="resourceType"
			:label="t('calendar_resource_management', 'Resource type')"
			:placeholder="t('calendar_resource_management', 'e.g. {type}', { type: 'projector' })" />

		<NcSelectUsers
			v-model="contactPerson"
			:inputLabel="t('calendar_resource_management', 'Contact person')"
			:loading="loadingUsers"
			:options="users"
			:placeholder="t('calendar_resource_management', 'Search for an account')"
			@search="searchUsers" />

		<NcSelect
			v-model="building"
			:inputLabel="t('calendar_resource_management', 'Building')"
			:options="buildingOptions"
			:placeholder="t('calendar_resource_management', 'Select a building')" />
	</EntityDialog>
</template>
