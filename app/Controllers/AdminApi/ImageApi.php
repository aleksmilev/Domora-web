<?php
declare(strict_types=1);

namespace App\Controllers\AdminApi;

use App\Core\Auth;
use App\Core\NotFoundException;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Models\AuditLog;
use App\Models\ImageRepository;
use App\Services\CacheInvalidator;
use App\Services\Images\ImageProcessor;
use App\Services\Images\ImageStore;

final class ImageApi
{
    private const MSG_SIZE = 'Максималният размер на файла е 15 MB.';

    private const MSG_UPLOAD = 'Качването не беше успешно. Опитайте отново.';

    public function __construct(
        private ImageProcessor $processor,
        private ImageStore $store,
        private ImageRepository $images,
        private AuditLog $audit,
        private Auth $auth,
        private CacheInvalidator $cache,
    ) {
    }

    public function upload(Request $request): Response
    {
        $file = $request->file('file');
        if ($file === null) {
            throw new ValidationException(self::MSG_UPLOAD, 'file');
        }

        $error = (int) ($file['error'] ?? \UPLOAD_ERR_NO_FILE);
        if ($error === \UPLOAD_ERR_INI_SIZE || $error === \UPLOAD_ERR_FORM_SIZE) {
            throw new ValidationException(self::MSG_SIZE, 'file');
        }
        if ($error !== \UPLOAD_ERR_OK) {
            throw new ValidationException(self::MSG_UPLOAD, 'file');
        }

        $tmp = $file['tmp_name'] ?? null;
        if (!is_string($tmp) || $tmp === '') {
            throw new ValidationException(self::MSG_UPLOAD, 'file');
        }

        if (!$this->isAcceptableUpload($tmp)) {
            throw new ValidationException(self::MSG_UPLOAD, 'file');
        }

        $cutoutRaw = $request->input('cutout');
        $isCutout = $cutoutRaw === '1' || $cutoutRaw === 1 || $cutoutRaw === true;

        $processed = $this->processor->process($tmp);
        $paths = $this->store->store($processed);
        $id = $this->images->create($paths, $processed, $isCutout);

        $this->audit->record(
            $this->auth->id(),
            'image_upload',
            'images',
            $id,
            'Качено изображение #' . $id,
            $request->ip(),
        );

        $row = $this->images->find($id);
        if ($row === null) {
            throw new \RuntimeException('Uploaded image row missing after insert.');
        }

        return Response::ok($this->images->toPublic($row))->withHeader('Cache-Control', 'no-store');
    }

    public function setCutout(Request $request): Response
    {
        $id = (int) ($request->attributes['id'] ?? 0);
        $row = $this->images->find($id);
        if ($row === null) {
            throw new NotFoundException();
        }

        $json = $request->json();
        if (!array_key_exists('isCutout', $json) || !is_bool($json['isCutout'])) {
            throw new ValidationException('Невалидни данни.', 'isCutout');
        }

        $this->images->setCutout($id, $json['isCutout']);
        $this->cache->purgeAll();
        $updated = $this->images->find($id);
        if ($updated === null) {
            throw new NotFoundException();
        }

        return Response::ok($this->images->toPublic($updated))->withHeader('Cache-Control', 'no-store');
    }

    private function isAcceptableUpload(string $tmp): bool
    {
        if (is_uploaded_file($tmp)) {
            return true;
        }
        // Integration tests cannot produce real PHP uploads; accept readable files in test only.
        return (string) config('env') === 'test' && is_file($tmp) && is_readable($tmp);
    }
}
