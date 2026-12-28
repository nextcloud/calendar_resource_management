/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type {
	Building,
	GroupOption,
	NewResource,
	NewRoom,
	NewVehicle,
	Resource,
	RestrictionState,
	Room,
	Story,
	User,
	Vehicle,
} from '../types/types.ts'

import axios, { isAxiosError } from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const baseUrl = '/apps/calendar_resource_management/admin'

/**
 * Read the translated message an endpoint answered a failed request with
 *
 * @param error The error the request failed with
 * @return The message, or null if the request failed without one
 */
export function responseErrorMessage(error: unknown): string | null {
	if (!isAxiosError<{ error?: unknown }>(error)) {
		return null
	}

	const message = error.response?.data?.error
	return typeof message === 'string' && message !== '' ? message : null
}

/**
 * Fetch the accounts that can be picked as the contact person of a room
 *
 * @param search Filter for the display name
 * @return List of accounts
 */
export async function fetchUsers(search = ''): Promise<User[]> {
	const response = await axios.get<User[]>(generateUrl(`${baseUrl}/users`), {
		params: { search },
	})
	return response.data
}

/**
 * Fetch all buildings
 *
 * @return List of buildings
 */
export async function fetchBuildings(): Promise<Building[]> {
	const response = await axios.get<Building[]>(generateUrl(`${baseUrl}/buildings`))
	return response.data
}

/**
 * Create a new building
 *
 * @param name Building name
 * @param address Building address
 * @return Created building
 */
export async function createBuilding(name: string, address: string): Promise<Building> {
	const response = await axios.post(generateUrl(`${baseUrl}/buildings`), {
		name,
		address,
	})
	return response.data
}

/**
 * Update a building
 *
 * @param id Building ID
 * @param name Building name
 * @param address Building address
 * @return Updated building
 */
export async function updateBuilding(id: number, name: string, address: string): Promise<Building> {
	const response = await axios.put(generateUrl(`${baseUrl}/buildings/${id}`), {
		name,
		address,
	})
	return response.data
}

/**
 * Delete a building
 *
 * @param id Building ID
 */
export async function deleteBuilding(id: number): Promise<void> {
	await axios.delete(generateUrl(`${baseUrl}/buildings/${id}`))
}

/**
 * Fetch all stories
 *
 * @return List of stories
 */
export async function fetchStories(): Promise<Story[]> {
	const response = await axios.get<Story[]>(generateUrl(`${baseUrl}/stories`))
	return response.data
}

/**
 * Create a new story
 *
 * @param name Story name
 * @param buildingId Building ID
 * @return Created story
 */
export async function createStory(name: string, buildingId: number | null): Promise<Story> {
	const response = await axios.post(generateUrl(`${baseUrl}/stories`), {
		name,
		buildingId,
	})
	return response.data
}

/**
 * Update a story
 *
 * @param id Story ID
 * @param name Story name
 * @param buildingId Building ID
 * @return Updated story
 */
export async function updateStory(id: number, name: string, buildingId: number | null): Promise<Story> {
	const response = await axios.put(generateUrl(`${baseUrl}/stories/${id}`), {
		name,
		buildingId,
	})
	return response.data
}

/**
 * Delete a story
 *
 * @param id Story ID
 */
export async function deleteStory(id: number): Promise<void> {
	await axios.delete(generateUrl(`${baseUrl}/stories/${id}`))
}

/**
 * Fetch all rooms
 *
 * @return List of rooms
 */
export async function fetchRooms(): Promise<Room[]> {
	const response = await axios.get<Room[]>(generateUrl(`${baseUrl}/rooms`))
	return response.data
}

/**
 * Create a new room
 *
 * @param data Room data
 * @return Created room
 */
export async function createRoom(data: NewRoom): Promise<Room> {
	const response = await axios.post(generateUrl(`${baseUrl}/rooms`), data)
	return response.data
}

/**
 * Update a room
 *
 * @param id Room ID
 * @param data Room data
 * @return Updated room
 */
export async function updateRoom(id: number, data: NewRoom): Promise<Room> {
	const response = await axios.put(generateUrl(`${baseUrl}/rooms/${id}`), data)
	return response.data
}

/**
 * Delete a room
 *
 * @param id Room ID
 */
export async function deleteRoom(id: number): Promise<void> {
	await axios.delete(generateUrl(`${baseUrl}/rooms/${id}`))
}

/**
 * Fetch all resources
 *
 * @return List of resources
 */
export async function fetchResources(): Promise<Resource[]> {
	const response = await axios.get<Resource[]>(generateUrl(`${baseUrl}/resources`))
	return response.data
}

/**
 * Create a new resource
 *
 * @param data Resource data
 * @return Created resource
 */
export async function createResource(data: NewResource): Promise<Resource> {
	const response = await axios.post(generateUrl(`${baseUrl}/resources`), data)
	return response.data
}

/**
 * Update a resource
 *
 * @param id Resource ID
 * @param data Resource data
 * @return Updated resource
 */
export async function updateResource(id: number, data: NewResource): Promise<Resource> {
	const response = await axios.put(generateUrl(`${baseUrl}/resources/${id}`), data)
	return response.data
}

/**
 * Delete a resource
 *
 * @param id Resource ID
 */
export async function deleteResource(id: number): Promise<void> {
	await axios.delete(generateUrl(`${baseUrl}/resources/${id}`))
}

/**
 * Fetch all vehicles
 *
 * @return List of vehicles
 */
export async function fetchVehicles(): Promise<Vehicle[]> {
	const response = await axios.get<Vehicle[]>(generateUrl(`${baseUrl}/vehicles`))
	return response.data
}

/**
 * Create a new vehicle
 *
 * @param data Vehicle data
 * @return Created vehicle
 */
export async function createVehicle(data: NewVehicle): Promise<Vehicle> {
	const response = await axios.post(generateUrl(`${baseUrl}/vehicles`), data)
	return response.data
}

/**
 * Update a vehicle
 *
 * @param id Vehicle ID
 * @param data Vehicle data
 * @return Updated vehicle
 */
export async function updateVehicle(id: number, data: NewVehicle): Promise<Vehicle> {
	const response = await axios.put(generateUrl(`${baseUrl}/vehicles/${id}`), data)
	return response.data
}

/**
 * Delete a vehicle
 *
 * @param id Vehicle ID
 */
export async function deleteVehicle(id: number): Promise<void> {
	await axios.delete(generateUrl(`${baseUrl}/vehicles/${id}`))
}

/**
 * Fetch groups available for resource restrictions.
 *
 * @param search Filter for the group name
 */
export async function fetchGroups(search = ''): Promise<GroupOption[]> {
	const response = await axios.get<Array<{ id: string, displayName: string }>>(generateUrl(`${baseUrl}/groups`), { params: { search } })
	return response.data.map((group) => ({ id: group.id, label: group.displayName }))
}

/**
 * Fetch restriction settings for an entity.
 *
 * @param entityType Kind of entry: resource, room or vehicle
 * @param id ID of the entry
 */
export async function fetchRestrictions(entityType: string, id: number): Promise<RestrictionState> {
	const response = await axios.get<RestrictionState>(generateUrl(`${baseUrl}/restrictions/${entityType}/${id}`))
	return response.data
}

/**
 * Replace restriction settings for an entity.
 *
 * @param entityType Kind of entry: resource, room or vehicle
 * @param id ID of the entry
 * @param state Restriction flag and allowed groups
 */
export async function updateRestrictions(entityType: string, id: number, state: RestrictionState): Promise<RestrictionState> {
	const response = await axios.put<RestrictionState>(generateUrl(`${baseUrl}/restrictions/${entityType}/${id}`), state)
	return response.data
}
