<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CalendarResourceManagement\Tests\Unit\AuditLog;

use OCA\CalendarResourceManagement\AuditLog\Operation;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use Test\TestCase;

class OperationTest extends TestCase {
	public function testOperationIdsMatchServerFormat(): void {
		foreach (Operation::cases() as $operation) {
			self::assertMatchesRegularExpression('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $operation->value);
			self::assertStringStartsWith('calendar_resource_management.', $operation->value);
		}
	}

	public function testEventCarriesMessageParametersAndOperation(): void {
		$event = Operation::StoryCreated->event('Floor %s was created in building %s', ['storyId' => 11, 'buildingId' => 5]);

		self::assertSame('Floor %s was created in building %s', $event->getLogMessage());
		self::assertSame(['storyId' => 11, 'buildingId' => 5], $event->getParameters());
		self::assertFalse($event->getObfuscateParameters());
		$this->assertOperation(Operation::StoryCreated, $event);
	}

	public function testNullParameterBecomesEmptyString(): void {
		$event = Operation::RoomDeleted->event('Room %s was deleted', ['roomId' => null]);

		self::assertSame(['roomId' => ''], $event->getParameters());
	}

	private function assertOperation(Operation $operation, CriticalActionPerformedEvent $event): void {
		if (method_exists($event, 'getOperation')) {
			self::assertSame($operation->value, $event->getOperation());
		}
	}
}
