<?php

declare(strict_types=1);

/*
 * Copyright (C) Ascensio System SIA, 2009-2026
 *
 * This program is a free software product. You can redistribute it and/or
 * modify it under the terms of the GNU Affero General Public License (AGPL)
 * version 3 as published by the Free Software Foundation, together with the
 * additional terms provided in the LICENSE file.
 *
 * This program is distributed WITHOUT ANY WARRANTY; without even the implied
 * warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. For
 * details, see the GNU AGPL at: https://www.gnu.org/licenses/agpl-3.0.html
 *
 * You can contact Ascensio System SIA by email at info@onlyoffice.com
 * or by postal mail at 20A-6 Ernesta Birznieka-Upisha Street, Riga,
 * LV-1050, Latvia, European Union.
 *
 * The interactive user interfaces in modified versions of the Program
 * are required to display Appropriate Legal Notices in accordance with
 * Section 5 of the GNU AGPL version 3.
 *
 * No trademark rights are granted under this License.
 *
 * All non-code elements of the Product, including illustrations,
 * icon sets, and technical writing content, are licensed under the
 * Creative Commons Attribution-ShareAlike 4.0 International License:
 * https://creativecommons.org/licenses/by-sa/4.0/legalcode
 *
 * This license applies only to such non-code elements and does not
 * modify or replace the licensing terms applicable to the Program's
 * source code, which remains licensed under the GNU Affero General
 * Public License v3.
 *
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Onlyoffice\Tests\PHP\Controller;

use OC\Files\FileInfo;
use OC\Files\Node\File;
use OCA\Onlyoffice\AppConfig;
use OCA\Onlyoffice\Controller\EditorController;
use OCA\Onlyoffice\Crypt;
use OCA\Onlyoffice\DocumentService;
use OCA\Onlyoffice\EmailManager;
use OCA\Onlyoffice\FileUtility;
use OCA\Onlyoffice\KeyManager;
use OCP\Files\Folder;
use OCP\Files\IFilenameValidator;
use OCP\Files\InvalidPathException;
use OCP\Files\IRootFolder;
use OCP\Files\Mount\IMountPoint;
use OCP\Files\NotPermittedException;
use OCP\IAvatarManager;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Lock\LockedException;
use OCP\Share\IManager;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Test\TestCase;

#[CoversClass(EditorController::class)]
#[AllowMockObjectsWithoutExpectations]
class EditorControllerTest extends TestCase {

    private const OPEN_ID = 10;
    private const EXISTING_ID = 20;
    private const URL = "https://docs.example.com/cache/output.pdf";

    private Folder&MockObject $folder;
    private DocumentService&MockObject $documentService;
    private IFilenameValidator&MockObject $filenameValidator;
    private EditorController $controller;

    protected function setUp(): void {
        parent::setUp();

        $this->folder = $this->createMock(Folder::class);
        $this->documentService = $this->createMock(DocumentService::class);
        $this->filenameValidator = $this->createMock(IFilenameValidator::class);

        $userFolder = $this->createStub(Folder::class);
        $userFolder->method("get")->willReturn($this->folder);
        $root = $this->createStub(IRootFolder::class);
        $root->method("getUserFolder")->willReturn($userFolder);

        $user = $this->createStub(IUser::class);
        $user->method("getUID")->willReturn("alice");
        $userSession = $this->createStub(IUserSession::class);
        $userSession->method("getUser")->willReturn($user);

        $appConfig = $this->createStub(AppConfig::class);
        $appConfig->method("isUserAllowedToUse")->willReturn(true);
        $appConfig->method("getDocumentServerUrl")->willReturn("https://docs.example.com/");
        $appConfig->method("replaceDocumentServerUrlToInternal")->willReturnArgument(0);

        $trans = $this->createStub(IL10N::class);
        $trans->method("t")->willReturnArgument(0);

        $this->controller = new EditorController(
            "onlyoffice",
            $this->createStub(IRequest::class),
            $root,
            $userSession,
            $this->createStub(IUserManager::class),
            $this->createStub(IURLGenerator::class),
            $trans,
            $this->createStub(LoggerInterface::class),
            $appConfig,
            $this->createStub(Crypt::class),
            $this->createStub(IManager::class),
            $this->createStub(IGroupManager::class),
            $this->createStub(FileUtility::class),
            $this->createStub(IAvatarManager::class),
            $this->createStub(EmailManager::class),
            $this->documentService,
            $this->createStub(KeyManager::class),
            $this->filenameValidator,
            null,
            null
        );
    }

    private function createFile(int $id, string $name = "report.pdf", bool $updateable = true): File&MockObject {
        $info = $this->createStub(FileInfo::class);
        $info->method("getId")->willReturn($id);
        $info->method("getName")->willReturn($name);
        $info->method("getMountPoint")->willReturn($this->createStub(IMountPoint::class));

        $file = $this->createMock(File::class);
        $file->method("getId")->willReturn($id);
        $file->method("isUpdateable")->willReturn($updateable);
        $file->method("getFileInfo")->willReturn($info);

        return $file;
    }

    private function folderContains(?File ...$filesOnEachLookup): void {
        $this->folder->method("nodeExists")->willReturnOnConsecutiveCalls(...array_map(fn(?File $file): bool => $file !== null, $filesOnEachLookup));
        $this->folder->method("get")->willReturnOnConsecutiveCalls(...array_values(array_filter($filesOnEachLookup)));
    }

    private function folderIsWritable(bool $writable = true): void {
        $this->folder->method("isCreatable")->willReturn($writable);
        $this->folder->method("isUpdateable")->willReturn($writable);
    }

    /**
     * Saves under the requested name, writing name and content in one step, when the name is free.
     */
    public function testSaveCreatesFileWhenNameIsFree(): void {
        $this->folderContains(null);
        $this->folderIsWritable();
        $this->folder->method("getNonExistingName")->willReturnArgument(0);
        $this->documentService->method("request")->willReturn("new");
        $this->folder->expects($this->once())->method("newFile")->with("report.pdf", "new")->willReturn($this->createFile(30));

        $data = $this->controller->save("report.pdf", "/", self::URL, fileId: self::OPEN_ID)->getData();

        $this->assertSame(30, $data["id"]);
    }

    /**
     * Asks what to do, without contacting the Document Server, when the name is taken.
     */
    public function testSaveReportsConflictBeforeDownloading(): void {
        $this->folderContains($this->createFile(self::EXISTING_ID));
        $this->documentService->expects($this->never())->method("request");

        $data = $this->controller->save("report.pdf", "/", self::URL, fileId: self::OPEN_ID)->getData();

        $this->assertSame(["exists" => true, "id" => self::EXISTING_ID, "name" => "report.pdf", "overwritable" => true], $data);
    }

    public static function refusedOverwriteProvider(): array {
        return [
            "open document"         => [self::OPEN_ID, true, self::OPEN_ID, self::OPEN_ID, false],
            "unknown open document" => [self::EXISTING_ID, true, self::EXISTING_ID, null, false],
            "read-only file"        => [self::EXISTING_ID, false, self::EXISTING_ID, self::OPEN_ID, false],
            "another file"          => [self::EXISTING_ID, true, 99, self::OPEN_ID, true],
            "no file confirmed"     => [self::EXISTING_ID, true, null, self::OPEN_ID, true],
        ];
    }

    #[DataProvider("refusedOverwriteProvider")]
    /**
     * Never overwrites a file the user did not confirm or that can not be overwritten, and asks again instead.
     */
    public function testSaveRefusesToOverwrite(int $existingId, bool $updateable, ?int $replaceId, ?int $fileId, bool $overwritable): void {
        $file = $this->createFile($existingId, updateable: $updateable);
        $file->expects($this->never())->method("putContent");
        $this->folderContains($file);
        $this->documentService->expects($this->never())->method("request");

        $data = $this->controller->save("report.pdf", "/", self::URL, EditorController::CONFLICT_OVERWRITE, $replaceId, $fileId)->getData();

        $this->assertTrue($data["exists"]);
        $this->assertSame($overwritable, $data["overwritable"]);
    }

    /**
     * Writes through the confirmed file, even in a folder where the user can not create files.
     */
    public function testSaveOverwritesConfirmedFile(): void {
        $file = $this->createFile(self::EXISTING_ID);
        $file->expects($this->once())->method("putContent")->with("new");
        $this->folderContains($file, $file);
        $this->folderIsWritable(false);
        $this->folder->expects($this->never())->method("newFile");
        $this->documentService->method("request")->willReturn("new");

        $data = $this->controller->save("report.pdf", "/", self::URL, EditorController::CONFLICT_OVERWRITE, self::EXISTING_ID, self::OPEN_ID)->getData();

        $this->assertSame(self::EXISTING_ID, $data["id"]);
    }

    /**
     * Leaves alone a file that took the name during the download and saves under a free name.
     */
    public function testSaveKeepsFileThatTookTheNameDuringDownload(): void {
        $confirmed = $this->createFile(self::EXISTING_ID);
        $confirmed->expects($this->never())->method("putContent");
        $other = $this->createFile(99);
        $other->expects($this->never())->method("putContent");
        $this->folderContains($confirmed, $other);
        $this->folder->method("getNonExistingName")->willReturn("report (2).pdf");
        $this->folder->expects($this->once())->method("newFile")->with("report (2).pdf", "new")->willReturn($this->createFile(30, "report (2).pdf"));
        $this->documentService->method("request")->willReturn("new");

        $data = $this->controller->save("report.pdf", "/", self::URL, EditorController::CONFLICT_OVERWRITE, self::EXISTING_ID, self::OPEN_ID)->getData();

        $this->assertSame("report (2).pdf", $data["name"]);
    }

    /**
     * Keeps the previous content when the Document Server returns nothing.
     */
    public function testSaveDoesNotOverwriteWithEmptyContent(): void {
        $file = $this->createFile(self::EXISTING_ID);
        $file->expects($this->never())->method("putContent");
        $this->folderContains($file, $file);
        $this->documentService->method("request")->willReturn("");

        $data = $this->controller->save("report.pdf", "/", self::URL, EditorController::CONFLICT_OVERWRITE, self::EXISTING_ID, self::OPEN_ID)->getData();

        $this->assertSame(["error" => "Download failed"], $data);
    }

    /**
     * Saves next to the existing file when the user keeps both.
     */
    public function testSaveKeepsBothFiles(): void {
        $this->folderIsWritable();
        $this->folder->method("getNonExistingName")->willReturn("report (2).pdf");
        $this->folder->expects($this->once())->method("newFile")->with("report (2).pdf", "new")->willReturn($this->createFile(30, "report (2).pdf"));
        $this->documentService->method("request")->willReturn("new");

        $data = $this->controller->save("report.pdf", "/", self::URL, EditorController::CONFLICT_KEEP_BOTH, fileId: self::OPEN_ID)->getData();

        $this->assertSame("report (2).pdf", $data["name"]);
    }

    public static function writeFailureProvider(): array {
        return [
            "locked file"   => [new LockedException("report.pdf"), "The file is locked and can not be overwritten"],
            "not permitted" => [new NotPermittedException(), "Can't create file"],
            "other failure" => [new \RuntimeException(), "Can't create file"],
        ];
    }

    #[DataProvider("writeFailureProvider")]
    /**
     * Reports a file that can not be written instead of failing with a server error.
     */
    public function testSaveReportsWriteFailure(\Exception $exception, string $message): void {
        $file = $this->createFile(self::EXISTING_ID);
        $file->method("putContent")->willThrowException($exception);
        $this->folderContains($file, $file);
        $this->documentService->method("request")->willReturn("new");

        $data = $this->controller->save("report.pdf", "/", self::URL, EditorController::CONFLICT_OVERWRITE, self::EXISTING_ID, self::OPEN_ID)->getData();

        $this->assertSame(["error" => $message], $data);
    }

    /**
     * Refuses a name Nextcloud does not allow, before looking into the folder.
     */
    public function testSaveRefusesInvalidName(): void {
        $this->filenameValidator->method("validateFilename")->willThrowException(new InvalidPathException("Not allowed"));
        $this->folder->expects($this->never())->method("nodeExists");
        $this->documentService->expects($this->never())->method("request");

        $data = $this->controller->save("a/b.pdf", "/", self::URL, fileId: self::OPEN_ID)->getData();

        $this->assertSame(["error" => "Not allowed"], $data);
    }

    /**
     * Refuses to create a file in a folder where the user can not create files.
     */
    public function testSaveRefusesFolderWithoutPermission(): void {
        $this->folderContains(null);
        $this->folderIsWritable(false);
        $this->documentService->expects($this->never())->method("request");

        $data = $this->controller->save("report.pdf", "/", self::URL, fileId: self::OPEN_ID)->getData();

        $this->assertSame(["error" => "You don't have enough permission to create"], $data);
    }
}
