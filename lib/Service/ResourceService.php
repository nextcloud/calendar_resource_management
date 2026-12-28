<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CalendarResourceManagement\Service;

use OCA\CalendarResourceManagement\Db\BuildingMapper;
use OCA\CalendarResourceManagement\Db\ResourceMapper;
use OCA\CalendarResourceManagement\Db\ResourceModel;
use OCA\CalendarResourceManagement\Db\RestrictionMapper;
use OCA\CalendarResourceManagement\Exception\EmailAlreadyUsedException;
use OCA\CalendarResourceManagement\Exception\ServiceException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\Security\ISecureRandom;

class ResourceService {
	/** @var string[] */
	private const ALLOWED_ORDER_BY = [
		'display_name',
		// ...
	];

	public function __construct(
		private ResourceMapper $resourceMapper,
		private RestrictionMapper $restrictionMapper,
		private BuildingMapper $buildingMapper,
		private ISecureRandom $secureRandom,
		private IL10N $l10n,
	) {
	}

	/**
	 * List all resources
	 */
	public function listResources(): array {
		return $this->resourceMapper->findAll();
	}

	/**
	 * Create a resource
	 *
	 * @throws ServiceException If the building does not exist.
	 * @throws EmailAlreadyUsedException If another resource already uses the email address.
	 */
	public function createResource(string $name, int $buildingId, string $email = '', string $resourceType = 'default', string $contactPersonUserId = ''): ResourceModel {
		// A resource without an existing building cannot be resolved by the calendar backend
		$this->assertBuildingExists($buildingId);

		try {
			$this->resourceMapper->findByEmail($email);
			throw new EmailAlreadyUsedException($this->l10n->t('A resource with this email address already exists'));
		} catch (DoesNotExistException) {
			// The email address is still free
		}

		$resource = new ResourceModel();
		$resource->setUid($this->secureRandom->generate(32, ISecureRandom::CHAR_LOWER . ISecureRandom::CHAR_DIGITS));
		$resource->setDisplayName($name);
		$resource->setEmail($email);
		$resource->setResourceType($resourceType);
		$resource->setBuildingId($buildingId);
		$resource->setContactPersonUserId($contactPersonUserId !== '' ? $contactPersonUserId : null);
		return $this->resourceMapper->insert($resource);
	}

	/**
	 * Update a resource
	 *
	 * @throws DoesNotExistException If the resource does not exist.
	 * @throws ServiceException If the building does not exist.
	 * @throws EmailAlreadyUsedException If another resource already uses the email address.
	 */
	public function updateResource(int $id, string $name, int $buildingId, string $email = '', string $resourceType = 'default', string $contactPersonUserId = ''): ResourceModel {
		$resource = $this->resourceMapper->find($id);
		$this->assertBuildingExists($buildingId);

		try {
			$existing = $this->resourceMapper->findByEmail($email);
			if ($existing->getId() !== $id) {
				throw new EmailAlreadyUsedException($this->l10n->t('A resource with this email address already exists'));
			}
		} catch (DoesNotExistException) {
			// The email address is still free
		}

		$resource->setDisplayName($name);
		$resource->setEmail($email);
		$resource->setResourceType($resourceType);
		$resource->setBuildingId($buildingId);
		$resource->setContactPersonUserId($contactPersonUserId !== '' ? $contactPersonUserId : null);
		return $this->resourceMapper->update($resource);
	}

	/**
	 * Delete a resource
	 *
	 * @throws DoesNotExistException If the resource does not exist.
	 */
	public function deleteResource(int $id): void {
		$resource = $this->resourceMapper->find($id);
		$this->resourceMapper->delete($resource);
	}

	/**
	 * @throws ServiceException If the building does not exist.
	 */
	private function assertBuildingExists(int $buildingId): void {
		try {
			$this->buildingMapper->find($buildingId);
		} catch (DoesNotExistException $e) {
			throw new ServiceException($this->l10n->t('Selected building does not exist'), previous: $e, httpCode: Http::STATUS_BAD_REQUEST);
		}
	}
}
