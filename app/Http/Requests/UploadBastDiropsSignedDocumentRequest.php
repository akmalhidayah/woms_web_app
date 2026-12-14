<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class UploadBastDiropsSignedDocumentRequest extends FormRequest
{
    public const MAX_FILE_KILOBYTES = 10240;

    public const MISSING_FILE_MESSAGE = 'Pilih file terlebih dahulu.';

    public static function errorBagFor(int $lhppId): string
    {
        return 'bastDiropsUpload'.$lhppId;
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->errorBag = self::errorBagFor((int) $this->route('lhppId'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'signed_document' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.self::MAX_FILE_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $file = $this->file('signed_document');
        $uploadError = $file instanceof UploadedFile ? $file->getError() : null;

        return [
            'signed_document.required' => self::MISSING_FILE_MESSAGE,
            'signed_document.file' => 'Pilih satu file PDF final DIROPS.',
            'signed_document.mimes' => 'Dokumen final DIROPS harus berupa PDF yang valid.',
            'signed_document.mimetypes' => 'Dokumen final DIROPS harus berupa PDF yang valid.',
            'signed_document.max' => 'Ukuran PDF final DIROPS maksimal 10 MB.',
            'signed_document.uploaded' => match ($uploadError) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran PDF melebihi batas upload server.',
                UPLOAD_ERR_PARTIAL => 'PDF hanya terkirim sebagian. Silakan unggah lagi.',
                default => 'Server gagal menerima PDF. Silakan coba lagi.',
            },
        ];
    }
}
