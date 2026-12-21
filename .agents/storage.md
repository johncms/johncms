# Storage & stored files

Two things, and they are not the same one:

* **`Johncms\Storage\StorageInterface`** — a disk. Bytes at a path. Knows nothing about the
  database.
* **`Johncms\Files\FileStore`** — files the CMS keeps track of: written to a disk **and**
  registered in the `files` table. This is what modules use.

**Never reach for `League\Flysystem` directly.** The library is a detail of one class,
`FlysystemStorage`, which is what makes an upgrade of it a one-file change. Same rule as
`ImageProcessorInterface` for Intervention and `HtmlSanitizerInterface` for HTMLPurifier.

## Storing an upload

The registry is the only correct way to put an attachment somewhere: it writes the file and the
row together, and undoes the file if the row fails.

```php
use Johncms\Files\FileStore;
use Johncms\Files\FileStoreException;
use Johncms\Http\UploadedFileMapper;

final readonly class UploadFileController
{
    public function __construct(
        private FileStore $files,
        private UploadedFileMapper $uploadedFileMapper,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $upload = $request->files->get('upload');
        if (! $upload instanceof UploadedFile) {
            return new JsonResponse(['error' => ['message' => __('Wrong data')]]);
        }

        try {
            $file = $this->files->storeUpload($this->uploadedFileMapper->fromUploadedFile($upload), 'guestbook');
        } catch (FileStoreException $exception) {
            return new JsonResponse(['error' => ['message' => $exception->getMessage()]], 500);
        }

        return new JsonResponse(['id' => $file->id, 'name' => $file->name, 'url' => $file->url]);
    }
}
```

The upload arrives as `UploadedFileDTO` — map it in the controller, never hand `Request` to a
service (`.agents/architecture.md`, "HTTP types stay in the HTTP layer").

| Method | Source of the file |
| --- | --- |
| `storeUpload($upload, $directory, $disk = null)` | one `UploadedFileDTO` |
| `storeUploads($uploads, $directory, $disk = null)` | several; the ones the browser failed to send are skipped |
| `storeLocalFile($path, $directory, $name = null, $disk = null)` | a file already on this server: an import, or what `ImageProcessorInterface` just wrote |
| `storeContents($contents, $name, $directory, $disk = null)` | something the CMS generated |

All four return `StoredFileDTO` (`id`, `name`, `size`, `url`) and throw `FileStoreException`.

Reading and removing:

| Method | What it does |
| --- | --- |
| `isRegistered($id)` | registry existence, without optional legacy metadata or resolving a disk URL |
| `find($id)` / `getByIds($ids)` | `StoredFileDTO`, or null / a list |
| `openStream($id)` | `StoredFileStream` for serving the file yourself |
| `delete($id)` / `deleteMany($ids)` | removes the row **and** the file |
| `filterIdsInDirectory($ids, $directory)` | of the given ids, the ones stored under that directory |

`deleteMany()` ignores anything in the array that is not an identifier, because attachments come
out of JSON columns. Both deletes are **idempotent**: deleting what is not there is not an error,
so no caller needs a `try/catch` around them.

## What happens when half of it fails

Decided in `FileStore`, and the two halves are ordered on purpose:

* **Storing** writes the file first; if the row cannot be inserted, the file just written is
  removed again. An identical file that was already there is left alone — it belongs to the rows
  registered before.
* **Deleting** removes the row first; if the disk then fails, it is **logged, not thrown**. A row
  pointing at nothing means broken links on pages; a file nobody points at costs bytes.
* **Identical contents share a path**, so both go through `FilePathLockInterface` for that path:
  storing checks for the bytes and inserts its row under the lock, deleting checks for other rows
  and removes the bytes under it. A copy stored while the last other copy is deleted either has
  its row in place before the check or writes the bytes again. `LocalFilePathLock` holds the
  processes of one server (`flock` in `data/locks/files`); several servers need a lock they share.
  A row inserted inside an outer transaction is invisible to the check until the commit, so
  store files outside one.

`FileStore` does not join a transaction of the caller. A file stored inside a rolled-back
`Capsule::transaction()` stays on the disk, so store files outside one, or delete them again
when the transaction fails.

The attachments of forum posts (`ForumPostFiles`, outside `FileStore`) are written as the last
step of the transaction of the post and deleted again on a failure the code sees. A process that
dies between the disk and the commit leaves a file no row of `cms_forum_files` points at; the
scheduled `forum:cleanup-orphan-files` (`CleanupOrphanForumFilesUseCase`) deletes those older
than a day.

## Pictures of the text editor

A picture uploaded from an editor exists before the record that shows it, so it needs an owner
nobody can forge. `Johncms\EditorUploads\EditorUploads` keeps one: the `editor_uploads` table
says who uploaded each file and which record holds it.

* A record type joins by implementing `EditorUploadConsumerInterface` (`ownerType()`,
  `directory()`); the container tags it. The upload route answers with
  `EditorImageUploadResponder::storeTracked($request, $ownerType, $userId)` — the route itself
  decides who may upload there.
* Saving the record calls `bind($ownerType, $id, $userId, $html)` inside its transaction. The
  `<img src>` of the text decide; the `attached_files[]` the editor posts are not read. Only the
  user's own unsent uploads and the pictures the record already holds are taken; a picture the
  edited text no longer shows is deleted after the commit.
* Deleting records calls `detach($ownerType, $ids)`, deleting an account `detachUser($id)`; the
  files go after the outermost commit (`TransactionManagerInterface::afterCommit()`).
* `editor-uploads:cleanup` removes, in the declared directories only, uploads never sent and
  files no row knows. A module therefore declares the consumer in the same change that moves its
  existing pictures into the table — before that, the cleanup would take them for strays.

## Disks

Configured in `config/autoload/filesystem.*.php`; a disk that is not listed, or a driver that is
not supported, is refused where the settings are read.

```php
'filesystem' => [
    'default' => 'local',
    'disks'   => [
        'local' => ['driver' => 'local', 'root' => UPLOAD_PATH, 'url' => '/upload', 'visibility' => 'public'],
    ],
],
```

Two drivers exist: `local`, and `s3` for an S3-compatible object store. The S3 one needs
`league/flysystem-aws-s3-v3`, which the CMS does not ship — configure the driver without it and
the disk refuses to build with a message saying what to install.

**Injecting a disk:** take `StorageInterface` when the disk is known at wiring time. Reach for
`StorageRegistryInterface::disk($name)` **only** where the name is learned at runtime — a row of
`files` says which disk its file is on. Asking a registry for a fixed name is a service locator
in disguise and hides the dependency from whoever reads the constructor.

Operations: `store`, `storeStream`, `storeFile`, `storeGenerated`, `read`, `readStream`,
`exists`, `delete`, `deleteDirectory`, `copy`, `size`, `mimeType`, `lastModified`, `url`,
`withLocalCopy`. Everything the disk cannot do arrives as `StorageException` — catch that, never
a flysystem type.

### Public and private disks

A disk with a `url` is public: the web server hands its files out, and `StoredFileDTO::url` is an
address under it. A disk with an empty `url` is private — put its root outside `public/` — and
its files are streamed by the `/file/{id}` route instead. Modules need no change either way: the
URL they render switches on its own.

Visibility (`public`/`private`) is a property of the **disk**, not of a single file, and it is
applied on every write: the local adapter otherwise leaves the mode to umask, and a strict umask
produces files the web server cannot read.

### Pictures, getID3, and anything else that needs a real path

`ImageProcessorInterface` and `FileInfo` work with paths, and a file on a remote disk has none.
`withLocalCopy()` bridges that:

```php
$disk->withLocalCopy($path, function (string $localPath) use ($processor): void {
    $processor->saveScaledDown($localPath, CACHE_PATH . 'preview.jpg', 200, 200);
});
```

A local disk passes the file itself and copies nothing; any other disk downloads it to a
temporary file and removes that file afterwards, whether the handler returned or threw. The copy
keeps the extension of the source, because that is what the image processor takes the output
format from.

### Writing a picture

Never hand the image processor a path of your own and hope it lands on the disk. `storeGenerated()`
gives it a path to write to and stores the result:

```php
$disk->storeGenerated('users/avatar/5.webp', fn(string $target) => $processor->saveCroppedDown($upload->tmpPath, $target, 400, 400));
```

## Where the files of the CMS live

Each area has a small class owning its directory, so a path is spelled out once:

| Class | Files |
| --- | --- |
| `Johncms\Users\UserImages` | avatar and profile photo |
| `Johncms\Modules\Album\Infrastructure\Storage\AlbumPhotoStorage` | pictures of the albums |
| `Johncms\Modules\Forum\Domain\Storage\ForumAttachmentStorageInterface` | attachments of forum messages |
| `Johncms\Modules\Library\Infrastructure\Storage\LibraryCoverStorage` | article covers, in three sizes |
| `Johncms\Modules\Mail\Application\Services\MailFileService` | mail attachments |
| `Johncms\Files\FileStore` | everything registered in the `files` table |

Add one when a new area needs files; do not spread `UPLOAD_PATH . '…'` through use cases again.

## Album image storage and upgrade

The album module keeps its own rows in `cms_album_files`. New uploads use the private
`albums` disk, with unique names and dimensions recorded on the row. A null `disk` identifies
a legacy image on the default disk. Configure S3 with a separate bucket whose public
access is blocked and leave its base URL empty.

Serve these images only through the album route, which checks access to the parent album.
The image can be opened from the older location during an upgrade. A missing source
triggers one reread of the record so a request can follow a concurrent disk switch.

Run `album:migrate-files` after the database upgrade. It copies each legacy record, switches
the record only after verifying the copy, then removes old files that no legacy record
still references. `tmb_name` marks pending cleanup during this process. A missing original
can be recovered from its legacy thumbnail. Old direct public URLs continue working until
their copies are removed. The task reports unreferenced files and removes those only with
`--delete-orphans`. System diagnostics shows pending records and cleanup.

## The downloads module stays on the filesystem

It works with real directories on purpose, and that is not a debt to pay off. Its categories
*are* directories: an administrator uploads files over FTP, points the module at the folder and
scans it, and the tree of the catalogue comes out of the tree on disk. Paths live in the database
(`download__files.dir`, relative to the project root) because they name a place a human put
something in.

A disk takes that away: an object store has no directories to scan, and a path only the CMS
understands cannot be filled over FTP. Converting the module would cost it the feature it exists
for, so leave `UPLOAD_PATH` and the direct filesystem calls in it alone.

Everything else goes through `FileStore` (registered files) or `StorageInterface` (files with no
row of their own, such as generated caches).
