---
source: 6f13483c83
description: How to store, read, and delete files without depending on the upload directory
---

# File storage (disks)

Avatars, forum attachments, article covers, and screenshots are files that need to be stored somewhere and served to visitors. Previously, each module handled this itself: `UPLOAD_PATH . 'users/album/' . $userId . '/'`, `mkdir()`, `unlink()`. Now a **disk**, `Johncms\Storage\StorageInterface`, sits between the code and the filesystem.

A disk is a place to store files: a directory on the server or an S3 object store. The code works the same way with either, so moving files to the cloud requires a configuration change, not changes to modules.

## The main rule

**Use `Johncms\Storage\StorageInterface`, not the library directly.**

The interface uses [Flysystem](https://flysystem.thephpleague.com/) internally, but its name should appear nowhere except in the single `FlysystemStorage` implementation. This way, upgrading the library requires a change to one file, not every place that stores files.

::: info
This is the same approach as [image processing](images.md) and [HTML sanitization](html-sanitizer.md): the caller says **what** it needs, and how it is done is an implementation detail.
:::

## How to use it

Inject the interface through the constructor to get the disk specified as the default in the configuration:

```php
<?php

declare(strict_types=1);

namespace Johncms\Modules\MyModule\Application\UseCases;

use Johncms\Http\UploadedFileDTO;
use Johncms\Storage\StorageException;
use Johncms\Storage\StorageInterface;
use Johncms\Modules\MyModule\Application\Exceptions\DocumentUploadException;

final readonly class UploadDocumentUseCase
{
    public function __construct(
        private StorageInterface $storage,
    ) {
    }

    public function execute(int $id, UploadedFileDTO $file): void
    {
        try {
            $this->storage->storeFile('documents/' . $id . '.pdf', $file->tmpPath);
        } catch (StorageException $exception) {
            throw new DocumentUploadException($exception->getMessage());
        }
    }
}
```

**Paths are always relative and use forward slashes.** They are relative to the disk root. The default disk's root is `public/upload`, so `documents/5.pdf` will be stored at `public/upload/documents/5.pdf`. Do not use `UPLOAD_PATH` or `DS` in paths.

**Directories are created automatically.** The disk creates any missing directories and sets permissions from the configuration.

### Operations

| Method | What it does |
|---|---|
| `store($path, $contents)` | Writes a string to a file, replacing its previous contents |
| `storeStream($path, $resource)` | The same, but reads from an open stream so the whole file need not be kept in memory |
| `storeFile($path, $localFile)` | Copies a file already on the server to the disk (upload, import) |
| `storeGenerated($path, $handler)` | Gives a handler a path to write to and stores the result on the disk |
| `read($path)` | Returns the file contents as a string |
| `readStream($path)` | Returns the contents as a stream, for serving a file to a visitor |
| `exists($path)` | Checks whether the file exists |
| `delete($path)` | Deletes a file. A missing file is not an error |
| `deleteDirectory($path)` | Deletes a directory and all its contents |
| `copy($from, $to)` | Copies a file within the disk |
| `size($path)` | Returns the size in bytes |
| `mimeType($path)` | Returns the MIME type |
| `lastModified($path)` | Returns the last modified time as a Unix timestamp |
| `url($path)` | Returns the address for serving the file, or an empty string |
| `withLocalCopy($path, $handler)` | Gives the handler a file on the local filesystem |

Anything the disk cannot do is reported as `Johncms\Storage\StorageException`. Catch it, not Flysystem exceptions.

### Writing images

The image processor writes to a path instead of memory, so use `storeGenerated()` for images. It provides a temporary path and stores the result on the disk.

```php
$this->storage->storeGenerated(
    'covers/' . $id . '.jpg',
    fn(string $target) => $this->imageProcessor->saveScaledDown($file->tmpPath, $target, 800, 600)
);
```

The temporary file is always deleted, whether the handler completes or throws an exception. Its extension matches the target's extension because the [image format comes from the extension](images.md).

### Reading where a real path is required

The image processor, `FileInfo`, and getID3 work only with a file path. If the disk is not on this server, there is no local path; `withLocalCopy()` provides one:

```php
$preview = $this->storage->withLocalCopy(
    'covers/' . $id . '.jpg',
    fn(string $path): string => $this->thumbnails->scaledDown($path, 200, 200)
);
```

On a local disk, the handler gets the file itself, with no copy. On a remote disk, the file is downloaded to a temporary location and deleted after the handler finishes, whether it succeeds or fails.

## Configuring disks

Disks are described in `config/autoload/filesystem.global.php` and can be overridden in `filesystem.local.php`. This file is not part of the distribution and survives CMS updates.

```php
return [
    'filesystem' => [
        // Disk used when none is specified
        'default' => 'local',

        'disks' => [
            'local' => [
                'driver'     => 'local',
                'root'       => UPLOAD_PATH,
                'url'        => '/upload',
                'visibility' => 'public',
                'permissions' => [
                    'file' => ['public' => 0644, 'private' => 0600],
                    'dir'  => ['public' => 0755, 'private' => 0700],
                ],
            ],
        ],
    ],
];
```

| Key | Purpose |
|---|---|
| `driver` | Disk backend: `local` or `s3` |
| `root` | Disk root directory (for `local`) |
| `url` | Base address where the web server serves disk files. Empty means the disk is private |
| `visibility` | `public` or `private`; sets the permissions of stored files |
| `permissions` | Permissions for each visibility mode |
| `options` | Driver settings: credentials, region, bucket |

An unknown driver name causes an error when the configuration is read; the system does not pretend it is a server directory.

### Permissions

Visibility is a property of the **disk**, not an individual file, and is applied on every write. This matters: otherwise, the local driver leaves file permissions to `umask`. On a server with a restrictive `umask` such as `0077`, an uploaded file gets permissions `0600`, and the web server cannot serve it. Directories created during a write also get their permissions from the configuration.

### S3 driver

The `s3` driver supports S3-compatible object stores, including AWS, Selectel, Yandex Object Storage, and MinIO. It requires a package not included with the CMS. The package pulls in the AWS SDK, which a site storing files locally does not need:

```bash
composer require league/flysystem-aws-s3-v3
```

```php
'media' => [
    'driver'  => 's3',
    // bucket address or CDN in front of it
    'url'     => 'https://files.example.com',
    'options' => [
        'bucket'     => 'my-bucket',
        'region'     => 'eu-central-1',
        'key'        => '…',
        'secret'     => '…',
        // for stores other than AWS
        'endpoint'   => 'https://s3.example.com',
        'path_style' => true,
        'prefix'     => '',
    ],
],
```

If the driver is configured but the package is not installed, the disk cannot be created and the error message includes the installation command.

### Public and private disks

A disk with a non-empty `url` is public: the web server serves its files directly, and `url()` returns an address under that prefix.

A disk with an empty `url` is private. Consider placing its root outside `public/`, for example in `data/`. The web server cannot see these files; the CMS serves them through `/file/{id}`, and `url()` returns an empty string.

::: info
Switching to a private disk does not break files [registered in the database](files.md): the address in `StoredFileDTO::$url` changes to `/file/{id}`, and modules continue to display the value they receive.
:::

Compared with a public directory, this makes it impossible to guess a file path or enumerate files. Deleting a record also makes its file unavailable immediately. The core does not yet check whether a visitor may access a file: attachments are linked to records differently in each module, and there is no common owner to ask.

## Multiple disks

If the disk is known in advance, inject `StorageInterface`; the container provides the default disk.

If the disk name is known only at runtime, for example because it is stored in the database next to the file, use `Johncms\Storage\StorageRegistryInterface`:

```php
$disk = $this->storages->disk($fileRow->storage);
```

::: warning
Do not request a disk with a known name from the registry. This hides the dependency from the constructor and turns the registry into a service locator.
:::

## Where CMS files are stored

Each file area keeps its paths in one place, so they are not spread across many use cases:

| Class | Files |
|---|---|
| `Johncms\Users\UserImages` | Avatar and profile photo |
| `Johncms\Modules\Album\Infrastructure\Storage\AlbumPhotoStorage` | Album photos |
| `Johncms\Modules\Forum\Infrastructure\Storage\ForumAttachmentStorage` | Forum post attachments |
| `Johncms\Modules\Library\Infrastructure\Storage\LibraryCoverStorage` | Library article covers |
| `Johncms\Modules\Mail\Application\Services\MailFileService` | Private message attachments |
| `Johncms\Files\FileStore` | Everything [registered in the `files` table](files.md) |

Create a similar class when your module adds its own file area. Inside it, use the disk and methods named for their purpose (`store`, `delete`, `url`); outside it, use identifiers rather than paths.

::: info
The Downloads module intentionally works directly with the filesystem, and there are no plans to move it to disks. Its categories are actual directories: administrators upload files over FTP and scan the directory, and the section tree is built from the directory tree on disk. This cannot work through a disk abstraction: object storage has no directories to scan, and a path known only to the CMS cannot be populated over FTP.
:::
