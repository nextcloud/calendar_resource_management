<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\CalendarResourceManagement\Controller;

use OCA\CalendarResourceManagement\AuditLog\Operation;
use OCA\CalendarResourceManagement\Db\AMapper;
use OCA\CalendarResourceManagement\Db\RestrictionMapper;
use OCA\CalendarResourceManagement\Db\RestrictionModel;
use OCA\CalendarResourceManagement\Exception\ServiceException;
use OCA\CalendarResourceManagement\Service\BuildingService;
use OCA\CalendarResourceManagement\Service\ResourceService;
use OCA\CalendarResourceManagement\Service\RoomService;
use OCA\CalendarResourceManagement\Service\StoryService;
use OCA\CalendarResourceManagement\Service\VehicleService;
use OCA\CalendarResourceManagement\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Calendar\Resource\IManager as IResourceManager;
use OCP\Calendar\Room\IManager as IRoomManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IGroupManager;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;
use Throwable;

class AdminController extends Controller {
	/** Largest value the integer columns of the database can store */
	private const MAX_DB_INTEGER = 2147483647;

	public function __construct(
		string $appName,
		IRequest $request,
		private BuildingService $buildingService,
		private StoryService $storyService,
		private RoomService $roomService,
		private ResourceService $resourceService,
		private VehicleService $vehicleService,
		private IRoomManager $roomManager,
		private IResourceManager $resourceManager,
		private IUserManager $userManager,
		private IGroupManager $groupManager,
		private RestrictionMapper $restrictionMapper,
		private IDBConnection $db,
		private LoggerInterface $logger,
		private IL10N $l10n,
		private IEventDispatcher $eventDispatcher,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * Accounts that can be picked as the contact person of a room.
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/admin/users')]
	public function getUsers(string $search = '', int $limit = 25): JSONResponse {
		$users = $this->userManager->searchDisplayName($search, max(1, min($limit, 100)));

		return new JSONResponse(array_map(
			static fn (IUser $user): array => [
				'id' => $user->getUID(),
				'displayName' => $user->getDisplayName(),
			],
			array_values($users),
		));
	}


	/**
	 * List groups available for resource restrictions.
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/admin/groups')]
	public function getGroups(string $search = ''): JSONResponse {
		$groups = $this->groupManager->search($search, 100, 0);
		$result = [];
		foreach ($groups as $group) {
			$result[] = ['id' => $group->getGID(), 'displayName' => $group->getDisplayName()];
		}
		return new JSONResponse($result);
	}

	/**
	 * Read restriction state and assigned groups for an entity.
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/admin/restrictions/{entityType}/{id}')]
	public function getRestrictions(string $entityType, int $id): JSONResponse {
		if (!in_array($entityType, ['resource', 'room', 'vehicle'], true)) {
			return $this->error($this->l10n->t('Unsupported resource type'), Http::STATUS_BAD_REQUEST);
		}
		try {
			$entity = AMapper::getMapper($entityType, $this->db)?->find($id);
			$groups = array_map(static fn (RestrictionModel $restriction): string => $restriction->getGroupId(),
				$this->restrictionMapper->findAllByEntityTypeAndId($entityType, $id, 1000, 0));
			return new JSONResponse([
				'restricted' => $entity->isRestricted(),
				'groupIds' => $groups,
			]);
		} catch (Throwable $e) {
			return $this->error($this->l10n->t('Resource does not exist'), Http::STATUS_NOT_FOUND);
		}
	}

	/**
	 * Replace an entity's restriction settings.
	 *
	 * @param list<string> $groupIds
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'PUT', url: '/admin/restrictions/{entityType}/{id}')]
	public function updateRestrictions(string $entityType, int $id, bool $restricted = false, array $groupIds = []): JSONResponse {
		if (!in_array($entityType, ['resource', 'room', 'vehicle'], true)) {
			return $this->error($this->l10n->t('Unsupported resource type'), Http::STATUS_BAD_REQUEST);
		}
		$groupIds = array_values(array_unique(array_filter($groupIds, 'is_string')));
		foreach ($groupIds as $groupId) {
			if (!$this->groupManager->groupExists($groupId)) {
				return $this->error($this->l10n->t('A selected group does not exist'), Http::STATUS_BAD_REQUEST);
			}
		}
		try {
			$mapper = AMapper::getMapper($entityType, $this->db);
			$entity = $mapper->find($id);
			$this->db->beginTransaction();
			$this->restrictionMapper->deleteAllByEntityTypeAndId($entityType, $id);
			foreach ($groupIds as $groupId) {
				$model = new RestrictionModel();
				$model->setEntityType($entityType);
				$model->setEntityId($id);
				$model->setGroupId($groupId);
				$this->restrictionMapper->insert($model);
			}
			$entity->setRestricted($restricted);
			$mapper->update($entity);
			$this->db->commit();
			if ($entityType === 'room') {
				$this->roomManager->update();
			} else {
				$this->resourceManager->update();
			}
			return new JSONResponse(['restricted' => $restricted, 'groupIds' => $groupIds]);
		} catch (Throwable $e) {
			$this->db->rollBack();
			$this->logger->error('Could not update resource restrictions', ['exception' => $e]);
			return $this->error($this->l10n->t('Could not save restrictions'), Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/admin/buildings')]
	public function getBuildings(): JSONResponse {
		return new JSONResponse($this->buildingService->listBuildings());
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'POST', url: '/admin/buildings')]
	public function createBuilding(string $name = '', string $address = ''): JSONResponse {
		if (trim($name) === '') {
			return $this->error($this->l10n->t('A name is required'), Http::STATUS_BAD_REQUEST);
		}

		try {
			$building = $this->buildingService->createBuilding($name, $address);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		$this->eventDispatcher->dispatchTyped(Operation::BuildingCreated->event('Building %s was created', ['buildingId' => $building->getId()]));

		return new JSONResponse($building, Http::STATUS_CREATED);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'PUT', url: '/admin/buildings/{id}')]
	public function updateBuilding(int $id, string $name = '', string $address = ''): JSONResponse {
		if (trim($name) === '') {
			return $this->error($this->l10n->t('A name is required'), Http::STATUS_BAD_REQUEST);
		}

		try {
			$building = $this->buildingService->updateBuilding($id, $name, $address);
		} catch (DoesNotExistException) {
			return $this->error($this->l10n->t('Building does not exist'), Http::STATUS_NOT_FOUND);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		// Rooms expose the building name and address in their metadata
		$this->roomManager->update();

		return new JSONResponse($building);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'DELETE', url: '/admin/buildings/{id}')]
	public function deleteBuilding(int $id): JSONResponse {
		try {
			$this->buildingService->deleteBuilding($id);
		} catch (DoesNotExistException) {
			return $this->error($this->l10n->t('Building does not exist'), Http::STATUS_NOT_FOUND);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		$this->eventDispatcher->dispatchTyped(Operation::BuildingDeleted->event('Building %s was deleted', ['buildingId' => $id]));

		$this->roomManager->update();
		$this->resourceManager->update();

		return new JSONResponse([], Http::STATUS_NO_CONTENT);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/admin/stories')]
	public function getStories(): JSONResponse {
		return new JSONResponse($this->storyService->listStories());
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'POST', url: '/admin/stories')]
	public function createStory(string $name = '', ?int $buildingId = null): JSONResponse {
		if (trim($name) === '') {
			return $this->error($this->l10n->t('A name is required'), Http::STATUS_BAD_REQUEST);
		}
		if ($buildingId === null) {
			return $this->error($this->l10n->t('A building has to be selected'), Http::STATUS_BAD_REQUEST);
		}

		try {
			$story = $this->storyService->createStory($name, $buildingId);
		} catch (ServiceException $e) {
			return $this->serviceError($e);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		$this->eventDispatcher->dispatchTyped(Operation::StoryCreated->event('Floor %s was created in building %s', ['storyId' => $story->getId(), 'buildingId' => $buildingId]));

		return new JSONResponse($story, Http::STATUS_CREATED);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'PUT', url: '/admin/stories/{id}')]
	public function updateStory(int $id, string $name = '', ?int $buildingId = null): JSONResponse {
		if (trim($name) === '') {
			return $this->error($this->l10n->t('A name is required'), Http::STATUS_BAD_REQUEST);
		}
		if ($buildingId === null) {
			return $this->error($this->l10n->t('A building has to be selected'), Http::STATUS_BAD_REQUEST);
		}

		try {
			$story = $this->storyService->updateStory($id, $name, $buildingId);
		} catch (DoesNotExistException) {
			return $this->error($this->l10n->t('Floor does not exist'), Http::STATUS_NOT_FOUND);
		} catch (ServiceException $e) {
			return $this->serviceError($e);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		// Rooms expose the story name and their building in their metadata
		$this->roomManager->update();

		return new JSONResponse($story);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'DELETE', url: '/admin/stories/{id}')]
	public function deleteStory(int $id): JSONResponse {
		try {
			$this->storyService->deleteStory($id);
		} catch (DoesNotExistException) {
			return $this->error($this->l10n->t('Floor does not exist'), Http::STATUS_NOT_FOUND);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		$this->eventDispatcher->dispatchTyped(Operation::StoryDeleted->event('Floor %s was deleted', ['storyId' => $id]));

		return new JSONResponse([], Http::STATUS_NO_CONTENT);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/admin/rooms')]
	public function getRooms(): JSONResponse {
		return new JSONResponse($this->roomService->listRooms());
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'POST', url: '/admin/rooms')]
	public function createRoom(
		string $name = '',
		?int $storyId = null,
		string $email = '',
		string $roomType = 'default',
		string $roomNumber = '',
		string $contactPersonUserId = '',
		?int $capacity = null,
		bool $hasPhone = false,
		bool $hasVideo = false,
		bool $hasTv = false,
		bool $hasProjector = false,
		bool $hasWhiteboard = false,
		bool $wheelchairAccessible = false,
	): JSONResponse {
		if (trim($name) === '') {
			return $this->error($this->l10n->t('A name is required'), Http::STATUS_BAD_REQUEST);
		}
		if ($storyId === null) {
			return $this->error($this->l10n->t('A floor has to be selected'), Http::STATUS_BAD_REQUEST);
		}
		if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			return $this->error($this->l10n->t('A valid email address is required'), Http::STATUS_BAD_REQUEST);
		}

		try {
			$room = $this->roomService->createRoom(
				$name,
				$storyId,
				$email,
				$roomType,
				$roomNumber,
				$contactPersonUserId,
				$capacity,
				$hasPhone,
				$hasVideo,
				$hasTv,
				$hasProjector,
				$hasWhiteboard,
				$wheelchairAccessible,
			);
		} catch (ServiceException $e) {
			return $this->serviceError($e);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		$this->eventDispatcher->dispatchTyped(Operation::RoomCreated->event('Room %s was created on floor %s', ['roomId' => $room->getId(), 'storyId' => $storyId]));

		$this->roomManager->update();

		return new JSONResponse($room, Http::STATUS_CREATED);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'PUT', url: '/admin/rooms/{id}')]
	public function updateRoom(
		int $id,
		string $name = '',
		?int $storyId = null,
		string $email = '',
		string $roomType = 'default',
		string $roomNumber = '',
		string $contactPersonUserId = '',
		?int $capacity = null,
		bool $hasPhone = false,
		bool $hasVideo = false,
		bool $hasTv = false,
		bool $hasProjector = false,
		bool $hasWhiteboard = false,
		bool $wheelchairAccessible = false,
	): JSONResponse {
		if (trim($name) === '') {
			return $this->error($this->l10n->t('A name is required'), Http::STATUS_BAD_REQUEST);
		}
		if ($storyId === null) {
			return $this->error($this->l10n->t('A floor has to be selected'), Http::STATUS_BAD_REQUEST);
		}
		if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			return $this->error($this->l10n->t('A valid email address is required'), Http::STATUS_BAD_REQUEST);
		}

		try {
			$room = $this->roomService->updateRoom(
				$id,
				$name,
				$storyId,
				$email,
				$roomType,
				$roomNumber,
				$contactPersonUserId,
				$capacity,
				$hasPhone,
				$hasVideo,
				$hasTv,
				$hasProjector,
				$hasWhiteboard,
				$wheelchairAccessible,
			);
		} catch (DoesNotExistException) {
			return $this->error($this->l10n->t('Room does not exist'), Http::STATUS_NOT_FOUND);
		} catch (ServiceException $e) {
			return $this->serviceError($e);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		$this->roomManager->update();

		return new JSONResponse($room);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'DELETE', url: '/admin/rooms/{id}')]
	public function deleteRoom(int $id): JSONResponse {
		try {
			$this->roomService->deleteRoom($id);
		} catch (DoesNotExistException) {
			return $this->error($this->l10n->t('Room does not exist'), Http::STATUS_NOT_FOUND);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		$this->eventDispatcher->dispatchTyped(Operation::RoomDeleted->event('Room %s was deleted', ['roomId' => $id]));

		$this->roomManager->update();

		return new JSONResponse([], Http::STATUS_NO_CONTENT);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/admin/resources')]
	public function getResources(): JSONResponse {
		return new JSONResponse($this->resourceService->listResources());
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'POST', url: '/admin/resources')]
	public function createResource(string $name = '', ?int $buildingId = null, string $email = '', string $resourceType = 'default', string $contactPersonUserId = ''): JSONResponse {
		if (trim($name) === '') {
			return $this->error($this->l10n->t('A name is required'), Http::STATUS_BAD_REQUEST);
		}
		if ($buildingId === null) {
			return $this->error($this->l10n->t('A building has to be selected'), Http::STATUS_BAD_REQUEST);
		}
		if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			return $this->error($this->l10n->t('A valid email address is required'), Http::STATUS_BAD_REQUEST);
		}
		if ($contactPersonUserId !== '' && !$this->userManager->userExists($contactPersonUserId)) {
			return $this->error($this->l10n->t('Selected contact person does not exist'), Http::STATUS_BAD_REQUEST);
		}

		try {
			$resource = $this->resourceService->createResource($name, $buildingId, $email, $resourceType, $contactPersonUserId);
		} catch (ServiceException $e) {
			return $this->serviceError($e);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		$this->eventDispatcher->dispatchTyped(Operation::ResourceCreated->event('Resource %s was created in building %s', ['resourceId' => $resource->getId(), 'buildingId' => $buildingId]));

		$this->resourceManager->update();

		return new JSONResponse($resource, Http::STATUS_CREATED);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'PUT', url: '/admin/resources/{id}')]
	public function updateResource(int $id, string $name = '', ?int $buildingId = null, string $email = '', string $resourceType = 'default', string $contactPersonUserId = ''): JSONResponse {
		if (trim($name) === '') {
			return $this->error($this->l10n->t('A name is required'), Http::STATUS_BAD_REQUEST);
		}
		if ($buildingId === null) {
			return $this->error($this->l10n->t('A building has to be selected'), Http::STATUS_BAD_REQUEST);
		}
		if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			return $this->error($this->l10n->t('A valid email address is required'), Http::STATUS_BAD_REQUEST);
		}
		if ($contactPersonUserId !== '' && !$this->userManager->userExists($contactPersonUserId)) {
			return $this->error($this->l10n->t('Selected contact person does not exist'), Http::STATUS_BAD_REQUEST);
		}

		try {
			$resource = $this->resourceService->updateResource($id, $name, $buildingId, $email, $resourceType, $contactPersonUserId);
		} catch (DoesNotExistException) {
			return $this->error($this->l10n->t('Resource does not exist'), Http::STATUS_NOT_FOUND);
		} catch (ServiceException $e) {
			return $this->serviceError($e);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		$this->resourceManager->update();

		return new JSONResponse($resource);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'DELETE', url: '/admin/resources/{id}')]
	public function deleteResource(int $id): JSONResponse {
		try {
			$this->resourceService->deleteResource($id);
		} catch (DoesNotExistException) {
			return $this->error($this->l10n->t('Resource does not exist'), Http::STATUS_NOT_FOUND);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		$this->eventDispatcher->dispatchTyped(Operation::ResourceDeleted->event('Resource %s was deleted', ['resourceId' => $id]));

		$this->resourceManager->update();

		return new JSONResponse([], Http::STATUS_NO_CONTENT);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/admin/vehicles')]
	public function getVehicles(): JSONResponse {
		return new JSONResponse($this->vehicleService->listVehicles());
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'POST', url: '/admin/vehicles')]
	public function createVehicle(string $name = '', ?int $buildingId = null, string $email = '', string $vehicleType = 'car', string $vehicleMake = '', string $vehicleModel = '', string $contactPersonUserId = '', bool $isElectric = false, ?int $range = null, ?int $seatingCapacity = null): JSONResponse {
		$error = $this->validateVehicle($name, $buildingId, $email, $vehicleType, $vehicleMake, $vehicleModel, $contactPersonUserId, $range, $seatingCapacity);
		if ($error !== null) {
			return $error;
		}

		try {
			$vehicle = $this->vehicleService->createVehicle($name, $buildingId, $email, $vehicleType, $vehicleMake, $vehicleModel, $contactPersonUserId, $isElectric, $range, $seatingCapacity);
		} catch (ServiceException $e) {
			return $this->serviceError($e);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		$this->resourceManager->update();

		return new JSONResponse($vehicle, Http::STATUS_CREATED);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'PUT', url: '/admin/vehicles/{id}')]
	public function updateVehicle(int $id, string $name = '', ?int $buildingId = null, string $email = '', string $vehicleType = 'car', string $vehicleMake = '', string $vehicleModel = '', string $contactPersonUserId = '', bool $isElectric = false, ?int $range = null, ?int $seatingCapacity = null): JSONResponse {
		$error = $this->validateVehicle($name, $buildingId, $email, $vehicleType, $vehicleMake, $vehicleModel, $contactPersonUserId, $range, $seatingCapacity);
		if ($error !== null) {
			return $error;
		}

		try {
			$vehicle = $this->vehicleService->updateVehicle($id, $name, $buildingId, $email, $vehicleType, $vehicleMake, $vehicleModel, $contactPersonUserId, $isElectric, $range, $seatingCapacity);
		} catch (DoesNotExistException) {
			return $this->error($this->l10n->t('Vehicle does not exist'), Http::STATUS_NOT_FOUND);
		} catch (ServiceException $e) {
			return $this->serviceError($e);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		$this->resourceManager->update();

		return new JSONResponse($vehicle);
	}

	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'DELETE', url: '/admin/vehicles/{id}')]
	public function deleteVehicle(int $id): JSONResponse {
		try {
			$this->vehicleService->deleteVehicle($id);
		} catch (DoesNotExistException) {
			return $this->error($this->l10n->t('Vehicle does not exist'), Http::STATUS_NOT_FOUND);
		} catch (Throwable $e) {
			return $this->unexpectedError($e);
		}

		$this->resourceManager->update();

		return new JSONResponse([], Http::STATUS_NO_CONTENT);
	}

	private function validateVehicle(string $name, ?int $buildingId, string $email, string $vehicleType, string $vehicleMake, string $vehicleModel, string $contactPersonUserId, ?int $range, ?int $seatingCapacity): ?JSONResponse {
		if (trim($name) === '') {
			return $this->error($this->l10n->t('A name is required'), Http::STATUS_BAD_REQUEST);
		}
		if ($buildingId === null) {
			return $this->error($this->l10n->t('A building has to be selected'), Http::STATUS_BAD_REQUEST);
		}
		if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			return $this->error($this->l10n->t('A valid email address is required'), Http::STATUS_BAD_REQUEST);
		}

		if (trim($vehicleType) === '') {
			return $this->error($this->l10n->t('A vehicle type is required'), Http::STATUS_BAD_REQUEST);
		}
		if (mb_strlen(trim($vehicleType)) > 255) {
			return $this->error($this->l10n->t('Vehicle type must not exceed 255 characters'), Http::STATUS_BAD_REQUEST);
		}
		if (trim($vehicleMake) === '' || trim($vehicleModel) === '') {
			// TRANSLATORS "Make" is the manufacturer of a vehicle, e.g. Volkswagen, and "model" its product name, e.g. Golf
			return $this->error($this->l10n->t('Vehicle make and model are required'), Http::STATUS_BAD_REQUEST);
		}
		if ($range !== null && ($range < 0 || $range > self::MAX_DB_INTEGER)) {
			// TRANSLATORS The distance a vehicle can travel with a full tank or battery
			return $this->error($this->l10n->t('Range must be between %1$s and %2$s', [0, self::MAX_DB_INTEGER]), Http::STATUS_BAD_REQUEST);
		}
		if ($seatingCapacity !== null && ($seatingCapacity < 0 || $seatingCapacity > self::MAX_DB_INTEGER)) {
			return $this->error($this->l10n->t('Seating capacity must be between %1$s and %2$s', [0, self::MAX_DB_INTEGER]), Http::STATUS_BAD_REQUEST);
		}
		if ($contactPersonUserId !== '' && !$this->userManager->userExists($contactPersonUserId)) {
			return $this->error($this->l10n->t('Selected contact person does not exist'), Http::STATUS_BAD_REQUEST);
		}

		return null;
	}

	private function error(string $message, int $status): JSONResponse {
		return new JSONResponse(['error' => $message], $status);
	}

	/**
	 * Answer with the message of a service failure that names an http code, treat the rest
	 * as unexpected.
	 */
	private function serviceError(ServiceException $e): JSONResponse {
		$httpCode = $e->getHttpCode();
		if ($httpCode === null) {
			return $this->unexpectedError($e);
		}

		return $this->error($e->getMessage(), $httpCode);
	}

	/**
	 * Log an unexpected failure and report it without leaking internals to the client.
	 */
	private function unexpectedError(Throwable $e): JSONResponse {
		$this->logger->error('Unexpected failure in the admin interface', ['exception' => $e]);

		return new JSONResponse([], Http::STATUS_INTERNAL_SERVER_ERROR);
	}
}
