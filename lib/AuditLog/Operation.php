<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CalendarResourceManagement\AuditLog;

use OCP\Log\Audit\CriticalActionPerformedEvent;

enum Operation: string {
	case BuildingCreated = 'calendar_resource_management.building.created';
	case BuildingDeleted = 'calendar_resource_management.building.deleted';
	case StoryCreated = 'calendar_resource_management.story.created';
	case StoryDeleted = 'calendar_resource_management.story.deleted';
	case RoomCreated = 'calendar_resource_management.room.created';
	case RoomDeleted = 'calendar_resource_management.room.deleted';
	case ResourceCreated = 'calendar_resource_management.resource.created';
	case ResourceDeleted = 'calendar_resource_management.resource.deleted';

	/**
	 * Builds the audit event; the operation is attached on servers whose event supports it (Nextcloud 36+).
	 * Null parameters are logged as empty strings, as admin_audit drops entries with null parameters.
	 *
	 * @param array<string, string|int|null> $parameters named scalar parameters
	 */
	public function event(string $message, array $parameters = []): CriticalActionPerformedEvent {
		$parameters = array_map(static fn (string|int|null $value): string|int => $value ?? '', $parameters);
		$arguments = [$message, $parameters, false];
		if (method_exists(CriticalActionPerformedEvent::class, 'getOperation')) {
			$arguments[] = $this->value;
		}
		return new CriticalActionPerformedEvent(...$arguments);
	}
}
