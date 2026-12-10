<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ParticipantDocument;
use App\Models\ParticipantProfile;
use App\Models\User;
use App\Models\CompetitionEdition;
use App\Models\ParticipantRegistration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
/**
 * Controller layer entrypoint.
 * Handles HTTP request/response orchestration for this module.
 */

class ParticipantDocumentController extends Controller
{
    /** S-01 tetap dipertahankan sebagai data historis, tetapi bukan alur aktif. */
    private const LEGACY_DOCUMENT_KEYS = ['formS01'];

    public function download(Request $request, ParticipantDocument $document): StreamedResponse
    {
        $user = $request->attributes->get('auth_user');
        abort_unless($user && (
            in_array($user->role, ['admin', 'super_admin'], true)
            || ($user->role === 'participant' && (int) $document->user_id === (int) $user->id)
        ), 403, 'Anda tidak berhak mengakses dokumen ini.');

        abort_unless($document->hasSafePath(), 404);
        $disk = Storage::disk('participant_documents');
        abort_unless($disk->exists($document->path), 404);

        $stream = $disk->readStream($document->path);
        abort_unless(is_resource($stream), 404, 'Dokumen tidak dapat dibaca.');

        return response()->streamDownload(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $document->original_name, [
            'Content-Type' => $document->mime_type ?: 'application/octet-stream',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    private function assertRequiredBiodata(User $user): void
    {
        $profile = $user->participantProfile;
        $values = $user->only(['name', 'email', 'phone']);
        $rules = [
            'name' => ['required', 'string'], 'email' => ['required', 'email'],
            'phone' => ['required', 'string'], 'national_id' => ['required', 'digits:16'],
            'birth_place' => ['required', 'string'], 'birth_date' => ['required', 'date', 'before_or_equal:today'],
            'height_cm' => ['required', 'numeric', 'gt:0'], 'education' => ['required', 'string'],
            'instagram' => ['required', 'string'],
            'agreement_no_agency' => ['required', 'in:yes,no'],
            'agreement_parent_permission' => ['required', 'in:yes,no'],
            'agreement_all_stages' => ['required', 'in:yes,no'],
            'motivation_statement' => ['required', 'string'],
            'contribution_idea' => ['required', 'string'],
            'public_speaking_experience' => ['required', 'string'],
        ];
        foreach (array_keys($rules) as $field) {
            if (! array_key_exists($field, $values)) $values[$field] = $profile?->{$field};
        }
        $values['education'] = trim(implode(' ', array_filter([
            $profile?->education_category, $profile?->education_institution,
            $profile?->education_degree, $profile?->education_major,
        ])));
        foreach ($values as &$value) { if (is_string($value)) $value = trim($value); }
        unset($value);
        validator($values, $rules, ['required' => 'Data wajib :attribute belum lengkap.'])->validate();
    }

    private const DOCUMENT_DEFINITIONS = [
        'identityCard' => ['label' => 'KTP / SIM / Paspor / Kartu Pelajar', 'required' => true, 'max_kb' => 5120],
        'closeUpPhoto' => ['label' => 'Foto Close Up 4R', 'required' => true, 'max_kb' => 3072],
        'fullBodyPhoto' => ['label' => 'Foto Full Body 4R', 'required' => true, 'max_kb' => 3072],
        'formS01' => ['label' => 'Formulir S-01', 'required' => false, 'max_kb' => 5120],
        'formS02' => ['label' => 'Formulir S-02', 'required' => false, 'max_kb' => 5120],
        'formS03' => ['label' => 'Formulir S-03', 'required' => false, 'max_kb' => 5120],
        'formS04' => ['label' => 'Formulir S-04', 'required' => false, 'max_kb' => 5120],
        'certificate' => ['label' => 'Sertifikat / Piagam Prestasi', 'required' => false, 'max_kb' => 5120],
    ];

    private function currentParticipant(Request $request): ?User
    {
        /** @var User|null $user */
        $user = $request->attributes->get('auth_user');
        if (! $user || $user->role !== 'participant') {
            return null;
        }

        return $user;
    }

    private function ensureProfile(User $user): ParticipantProfile
    {
        return $user->participantProfile()->firstOrCreate([
            'user_id' => $user->id,
        ]);
    }

    private function activeEdition(): ?CompetitionEdition
    {
        return CompetitionEdition::active();
    }

    private function activeRegistration(User $user): ?ParticipantRegistration
    {
        $edition = $this->activeEdition();
        return $edition ? ParticipantRegistration::query()->where('edition_id', $edition->id)->where('user_id', $user->id)->first() : null;
    }

    private function participantPayload(User $user): array
    {
        $profile = $this->ensureProfile($user);
        $edition = $this->activeEdition();
        $registration = $this->activeRegistration($user);
        $documents = $user->participantDocuments()
            ->when($edition, fn ($query) => $query->where(function ($scope) use ($edition): void {
                $scope->where('edition_id', $edition->id)->orWhereNull('edition_id');
            }))
            ->orderByDesc('id')->get()->map(fn ($doc) => [
            'key' => $doc->document_key,
            'label' => $doc->label,
            'required' => (bool) $doc->is_required,
            'status' => $doc->status,
            'original_name' => $doc->original_name,
            'size_bytes' => $doc->size_bytes,
            'mime_type' => $doc->mime_type,
            'path' => $doc->path,
            'url' => $doc->url,
            'uploaded_at' => $doc->uploaded_at?->toISOString(),
            'note' => $doc->note,
        ])->reject(fn (array $document): bool => in_array($document['key'], self::LEGACY_DOCUMENT_KEYS, true))->unique('key')->values()->all();

        return [
            'id' => $user->id,
            'edition' => $edition ? ['id' => $edition->id, 'year' => $edition->year, 'name' => $edition->name, 'registration_is_open' => $edition->registrationIsOpen()] : null,
            'registration_status' => $registration?->status,
            'participant_number' => $registration?->participant_number ?: $registration?->audition_number,
            'audition_number' => $registration?->audition_number ?: $registration?->participant_number,
            'participant_code' => $registration?->participant_code,
            'submitted_to_admin' => $registration?->status === 'submitted',
            'submitted_to_admin_at' => $registration?->submitted_at?->toISOString(),
            'eliminated_in_audition' => (bool) $registration?->eliminated_in_audition,
            'eliminated_at' => $registration?->eliminated_at?->toISOString(),
            'documents' => $documents,
        ];
    }

    private function nextAuditionNumber(int $editionId): string
    {
        $numbers = ParticipantRegistration::query()
            ->where('edition_id', $editionId)
            ->where(function ($query): void {
                $query->whereNotNull('audition_number')
                    ->orWhereNotNull('participant_number');
            })
            ->lockForUpdate()
            ->get(['audition_number', 'participant_number']);

        $max = 0;
        foreach ($numbers as $number) {
            foreach ([(string) ($number->audition_number ?? ''), (string) ($number->participant_number ?? '')] as $raw) {
                if (preg_match('/^(?:AUD|P)-(\d+)$/', $raw, $matches)) {
                    $current = (int) $matches[1];
                    if ($current > $max) {
                        $max = $current;
                    }
                }
            }
        }

        return 'AUD-'.str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }

    private function assertNotEliminated(ParticipantProfile $profile): void
    {
        if ($profile->eliminated_in_audition) {
            throw ValidationException::withMessages([
                'selection_status' => ['Anda sudah tereliminasi pada tahap audisi dan tidak dapat melanjutkan proses berikutnya.'],
            ]);
        }
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->currentParticipant($request);
        if (! $user) {
            return response()->json(['message' => 'Akses hanya untuk peserta.'], 403);
        }

        return response()->json([
            'message' => 'Data dokumen peserta berhasil diambil.',
            'data' => $this->participantPayload($user->fresh()),
        ]);
    }

    public function upload(Request $request): JsonResponse
    {
        $user = $this->currentParticipant($request);
        if (! $user) {
            return response()->json(['message' => 'Akses hanya untuk peserta.'], 403);
        }

        $edition = $this->activeEdition();
        $registration = $this->activeRegistration($user);
        if (! $edition || ! $registration) {
            return response()->json(['message' => 'Klik Daftar Edisi terlebih dahulu sebelum mengunggah dokumen.'], 422);
        }
        if (! $edition->registrationIsOpen()) {
            return response()->json(['message' => 'Pendaftaran sedang ditutup.'], 422);
        }
        if ($registration->eliminated_in_audition) {
            return response()->json(['message' => 'Anda sudah tereliminasi pada tahap audisi.'], 422);
        }

        $validated = $request->validate([
            'document_key' => ['required', 'string'],
            'file' => ['required', 'file', 'max:5120', 'mimes:jpg,jpeg,png,pdf,webp'],
        ]);

        $documentKey = $validated['document_key'];
        if (in_array($documentKey, self::LEGACY_DOCUMENT_KEYS, true)) {
            throw ValidationException::withMessages([
                'document_key' => ['Dokumen S-01 tidak lagi diunggah sebagai persyaratan. Lengkapi data melalui halaman biodata peserta.'],
            ]);
        }
        if (! array_key_exists($documentKey, self::DOCUMENT_DEFINITIONS)) {
            throw ValidationException::withMessages([
                'document_key' => ['Jenis dokumen tidak valid.'],
            ]);
        }

        $file = $request->file('file');
        if (! $file) {
            throw ValidationException::withMessages([
                'file' => ['File dokumen tidak ditemukan.'],
            ]);
        }

        $definition = self::DOCUMENT_DEFINITIONS[$documentKey];
        $maxBytes = ((int) $definition['max_kb']) * 1024;
        if ($file->getSize() > $maxBytes) {
            throw ValidationException::withMessages([
                'file' => ['Ukuran file melebihi batas untuk dokumen ini.'],
            ]);
        }

        /** @var ParticipantDocument|null $existing */
        $existing = $user->participantDocuments()
            ->where('edition_id', $edition->id)
            ->where('document_key', $documentKey)
            ->first();
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $path = 'participant-documents/'.$user->id.'/'.$documentKey.'-'.Str::uuid().'.'.$extension;
        Storage::disk('participant_documents')->put($path, file_get_contents($file->getRealPath()));

        ParticipantDocument::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'edition_id' => $edition->id,
                'document_key' => $documentKey,
            ],
            [
                'label' => $definition['label'],
                'is_required' => (bool) $definition['required'],
                'status' => 'submitted',
                'original_name' => $file->getClientOriginalName(),
                'size_bytes' => (int) $file->getSize(),
                'mime_type' => $file->getMimeType(),
                'path' => $path,
                'url' => '/storage/'.$path,
                'uploaded_at' => now(),
                'note' => null,
            ]
        );

        if ($existing && $existing->hasSafePath()) {
            Storage::disk('participant_documents')->delete($existing->path);
            Storage::disk('public')->delete($existing->path);
        }

        $registration->status = 'draft';
        $registration->submitted_at = null;
        $registration->save();

        return response()->json([
            'message' => 'Dokumen berhasil diupload.',
            'data' => $this->participantPayload($user->fresh()),
        ]);
    }

    public function submit(Request $request): JsonResponse
    {
        $user = $this->currentParticipant($request);
        if (! $user) {
            return response()->json(['message' => 'Akses hanya untuk peserta.'], 403);
        }

        $edition = $this->activeEdition();
        $registration = $this->activeRegistration($user);
        if (! $edition || ! $registration) return response()->json(['message' => 'Mulai pendaftaran edisi aktif terlebih dahulu.'], 422);
        if (! $edition->registrationIsOpen()) return response()->json(['message' => 'Pendaftaran sedang ditutup oleh panitia.'], 422);
        if ($registration->eliminated_in_audition) return response()->json(['message' => 'Anda sudah tereliminasi pada tahap audisi.'], 422);

        $this->assertRequiredBiodata($user);

        $documents = $user->participantDocuments()
            ->where(function ($scope) use ($edition): void {
                $scope->where('edition_id', $edition->id)->orWhereNull('edition_id');
            })
            ->whereIn('document_key', array_keys(self::DOCUMENT_DEFINITIONS))
            ->orderByDesc('id')->get()->unique('document_key')
            ->keyBy('document_key');
        $missingRequired = [];
        foreach (self::DOCUMENT_DEFINITIONS as $key => $definition) {
            if (! $definition['required']) {
                continue;
            }

            /** @var ParticipantDocument|null $doc */
            $doc = $documents->get($key);
            if (! $doc || ! is_string($doc->path) || $doc->path === '') {
                $missingRequired[] = $definition['label'];
            }
        }

        if (! empty($missingRequired)) {
            return response()->json([
                'message' => 'Berkas wajib belum lengkap.',
                'errors' => [
                    'documents' => ['Mohon lengkapi semua berkas wajib sebelum submit.'],
                    'missing_required_labels' => $missingRequired,
                ],
            ], 422);
        }

        DB::transaction(function () use ($user, $edition): void {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            /** @var ParticipantRegistration $registration */
            $registration = ParticipantRegistration::query()
                ->where('edition_id', $edition->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $registration->audition_number && ! $registration->participant_number) {
                $auditionNumber = $this->nextAuditionNumber($edition->id);
                $registration->audition_number = $auditionNumber;
                // Pertahankan field lama agar kompatibel dengan UI lama.
                $registration->participant_number = $auditionNumber;
            } elseif (! $registration->audition_number && $registration->participant_number) {
                $registration->audition_number = $registration->participant_number;
            } elseif ($registration->audition_number && ! $registration->participant_number) {
                $registration->participant_number = $registration->audition_number;
            }

            $profile = ParticipantProfile::query()->with(['identity', 'measurement', 'background', 'statement'])->where('user_id', $user->id)->first();
            $registration->status = 'submitted';
            $registration->submitted_at = now();
            $registration->gender = $profile?->gender;
            $registration->biodata_snapshot = [
                'user' => $user->only(['name', 'email', 'phone']),
                'profile' => $profile?->toArray(),
            ];
            $registration->save();

            // Kompatibilitas sementara untuk bagian UI lama yang masih membaca profil akun.
            if ($profile) {
                $profile->participant_number = $registration->participant_number;
                $profile->audition_number = $registration->audition_number;
                $profile->submitted_to_admin = true;
                $profile->submitted_to_admin_at = $registration->submitted_at;
                $profile->save();
            }
        });

        $fresh = $user->fresh();

        return response()->json([
            'message' => 'Berkas berhasil dikirim ke admin untuk verifikasi.',
            'data' => $this->participantPayload($fresh),
        ]);
    }
}
