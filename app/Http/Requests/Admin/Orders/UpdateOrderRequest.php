<?php

namespace App\Http\Requests\Admin\Orders;

use App\Domain\Orders\Enums\OrderUserNoteStatus;
use App\Models\Order;
use App\Models\UnitWork;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateOrderRequest extends FormRequest
{
    private const NO_SECTION = 'Tidak ada seksi';

    private const MAX_BIAYA = 9999999999999999;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Order $order */
        $order = $this->route('order');
        $status = (string) $this->input('catatan_status');
        $usesWorkshopRegu = in_array($status, [
            OrderUserNoteStatus::ApprovedWorkshop->value,
            OrderUserNoteStatus::ApprovedWorkshopJasa->value,
        ], true);
        $isExistingWorkshopOrder = in_array($order->catatan_status?->value, [
            OrderUserNoteStatus::ApprovedWorkshop->value,
            OrderUserNoteStatus::ApprovedWorkshopJasa->value,
        ], true);
        $isWorkshopOrder = $usesWorkshopRegu || $isExistingWorkshopOrder;
        $detailOptions = Order::userNoteDetailOptions()[$status] ?? null;

        // Pelayanan Material hanya relevan untuk order bengkel; pada status lain field diabaikan (tidak ikut validated()).
        $materialServiceRules = $usesWorkshopRegu
            ? ['pelayanan_material' => ['nullable', 'boolean']]
            : [];

        return $materialServiceRules + [
            'nomor_order' => [
                'required',
                'string',
                'max:100',
                Rule::unique('orders', 'nomor_order')->ignore($order->id),
                function (string $attribute, mixed $value, \Closure $fail) use ($order): void {
                    $candidate = is_scalar($value) ? (string) $value : '';
                    if ($candidate !== trim((string) $order->nomor_order) && Order::isUnsafeRouteSegment($candidate)) {
                        $fail('Nomor order tidak boleh hanya berupa titik (. / ..) atau mengandung karakter /, \\, ?, #, %.');
                    }
                },
            ],
            'notifikasi' => ['nullable', 'string', 'max:255', Rule::unique('orders', 'notifikasi')->ignore($order->id)],
            'nama_pekerjaan' => ['required', 'string', 'max:255'],
            'unit_kerja' => ['required', 'string', 'max:255'],
            'seksi' => ['required', 'string', 'max:255'],
            'deskripsi' => ['required', 'string'],
            'prioritas' => ['required', Rule::in(array_keys(Order::priorityOptions()))],
            'tanggal_order' => ['required', 'date'],
            'target_selesai' => ['required', 'date', 'after_or_equal:tanggal_order'],
            'biaya' => $isWorkshopOrder
                ? ['nullable', 'integer', 'min:0', 'max:'.self::MAX_BIAYA]
                : ['prohibited'],
            'pic_user' => $isExistingWorkshopOrder
                ? ['nullable', 'string', 'max:255']
                : ['prohibited'],
            'catatan_status' => ['required', Rule::in(array_keys(OrderUserNoteStatus::options()))],
            'catatan' => $detailOptions !== null
                ? [$usesWorkshopRegu ? 'required' : 'nullable', 'string', Rule::in($detailOptions)]
                : ['nullable', 'string'],
            'exclude_from_efficiency' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [
            'unit_kerja' => trim((string) $this->input('unit_kerja')),
            'seksi' => $this->normalizeSection($this->input('seksi')),
        ];

        if (is_string($this->input('nomor_order'))) {
            $merge['nomor_order'] = trim($this->input('nomor_order'));
        }

        $this->merge($merge);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->hasAny(['unit_kerja', 'seksi'])) {
                return;
            }

            /** @var Order|null $order */
            $order = $this->route('order');

            if ($order && $this->structurePairIsUnchanged($order)) {
                return;
            }

            $this->validateStructurePair($validator);
        });
    }

    public function messages(): array
    {
        return [
            'nomor_order.required' => 'Nomor order wajib diisi.',
            'nomor_order.unique' => 'Nomor order ini sudah digunakan.',
            'notifikasi.unique' => 'Nomor notifikasi ini sudah digunakan.',
            'target_selesai.after_or_equal' => 'Target selesai tidak boleh lebih awal dari tanggal order.',
            'unit_kerja.required' => 'Unit Kerja wajib dipilih.',
            'seksi.required' => 'Seksi wajib dipilih.',
            'biaya.integer' => 'Biaya harus berupa nominal Rupiah tanpa pecahan.',
            'biaya.min' => 'Biaya tidak boleh bernilai negatif.',
            'biaya.max' => 'Biaya melebihi batas nominal yang dapat disimpan.',
            'pelayanan_material.boolean' => 'Pilihan Pelayanan Material tidak valid.',
            'catatan.required' => 'Regu Bengkel wajib dipilih untuk Order Pekerjaan Bengkel.',
            'catatan.in' => 'Regu Bengkel yang dipilih tidak valid.',
        ];
    }

    public function attributes(): array
    {
        return [
            'nomor_order' => 'nomor order',
            'notifikasi' => 'nomor notifikasi',
            'nama_pekerjaan' => 'nama pekerjaan',
            'unit_kerja' => 'unit kerja',
            'target_selesai' => 'target selesai',
            'biaya' => 'biaya',
            'pic_user' => 'PIC User',
            'catatan_status' => 'status catatan',
        ];
    }

    private function structurePairIsUnchanged(Order $order): bool
    {
        return trim((string) $order->unit_kerja) === $this->string('unit_kerja')->toString()
            && $this->normalizeSection($order->seksi) === $this->string('seksi')->toString();
    }

    private function validateStructurePair(Validator $validator): void
    {
        $unit = UnitWork::query()
            ->with('sections:id,unit_work_id,name')
            ->where('name', $this->string('unit_kerja')->toString())
            ->first();

        if (! $unit) {
            $validator->errors()->add(
                'unit_kerja',
                'Unit Kerja yang dipilih tidak terdaftar pada Struktur Organisasi.'
            );

            return;
        }

        $section = $this->string('seksi')->toString();

        if ($unit->sections->isEmpty()) {
            if ($section !== self::NO_SECTION) {
                $validator->errors()->add(
                    'seksi',
                    'Unit Kerja ini tidak memiliki seksi. Gunakan pilihan "Tidak ada seksi".'
                );
            }

            return;
        }

        if (! $unit->sections->contains('name', $section)) {
            $validator->errors()->add(
                'seksi',
                'Seksi yang dipilih tidak terdaftar pada Unit Kerja tersebut.'
            );
        }
    }

    private function normalizeSection(mixed $section): string
    {
        $normalized = trim((string) $section);

        return $normalized === 'General' ? self::NO_SECTION : $normalized;
    }
}
