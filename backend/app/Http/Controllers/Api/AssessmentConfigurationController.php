<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Assessment\AssessmentConfiguration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AssessmentConfigurationController extends Controller
{
    public function __construct(private AssessmentConfiguration $configuration) {}

    public function show(Request $request, int $edition): JsonResponse
    {
        return response()->json(['data' => $this->configuration->read($edition, $request->attributes->get('auth_user'))]);
    }

    public function winnersPreview(int $edition): JsonResponse
    {
        $selected = \App\Models\CompetitionEdition::findOrFail($edition);
        if ($selected->assessment_formula !== \App\Services\Assessment\AssessmentRules::FORMULA) {
            return response()->json(['message' => 'Preview juara otomatis hanya tersedia untuk formula baru.'], 409);
        }

        return response()->json(['data' => app(\App\Services\Assessment\AssessmentWinners::class)->preview($selected)]);
    }

    public function weights(Request $request, int $edition): JsonResponse
    {
        $this->configuration->weights($edition, $request->attributes->get('auth_user'), $request->all());

        return $this->saved($request, $edition);
    }

    public function criteria(Request $request, int $edition, string $stage): JsonResponse
    {
        $this->configuration->criteria($edition, $stage, $request->attributes->get('auth_user'), $request->all());

        return $this->saved($request, $edition);
    }

    public function schedule(Request $request, int $edition, string $stage): JsonResponse
    {
        $this->configuration->schedule($edition, $stage, $request->attributes->get('auth_user'), $request->all());

        return $this->saved($request, $edition);
    }

    public function assignments(Request $request, int $edition, string $stage): JsonResponse
    {
        $this->configuration->assignments($edition, $stage, $request->attributes->get('auth_user'), $request->all());

        return $this->saved($request, $edition);
    }

    private function saved(Request $request, int $edition): JsonResponse
    {
        return response()->json(['message' => 'Konfigurasi penilaian berhasil disimpan.', 'data' => $this->configuration->read($edition, $request->attributes->get('auth_user'))]);
    }
}
