<?php

namespace App\Services\Sop;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

class SopApprovalWorkflow
{
    /** @return array{drafter_id: string, reviewer_ids: list<string>, establisher_ids: list<string>}|null */
    public function settings(?string $organization): ?array
    {
        $configuration = DB::table('sop_approval_settings')
            ->where('organization_code', $organization ?? '')
            ->value('configuration');

        return $configuration === null ? null : json_decode($configuration, true, flags: JSON_THROW_ON_ERROR);
    }

    /** @param array{drafter_id: string, reviewer_ids: list<string>, establisher_ids: list<string>} $configuration */
    public function saveSettings(?string $organization, array $configuration): void
    {
        DB::table('sop_approval_settings')->upsert([
            'organization_code' => $organization ?? '',
            'configuration' => json_encode($configuration, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ], ['organization_code'], ['configuration', 'updated_at']);
    }

    /** @return array{can_submit: bool, drafter: string, reviewers: array<string, string>, establishers: array<string, string>}|null */
    public function draftSettings(User $user): ?array
    {
        $settings = $this->settings($user->organization_id ?? $user->organization_code);
        if ($settings === null) {
            return null;
        }

        $people = $this->activeNames([$settings['drafter_id'], ...$settings['reviewer_ids'], ...$settings['establisher_ids']]);

        return [
            'can_submit' => $settings['drafter_id'] === $user->getKey(),
            'drafter' => $people[$settings['drafter_id']] ?? 'Akun tidak aktif',
            'reviewers' => array_intersect_key($people, array_flip($settings['reviewer_ids'])),
            'establishers' => array_intersect_key($people, array_flip($settings['establisher_ids'])),
        ];
    }

    /**
     * @param  array{title: string, template: string, visibility: string, effective_date?: string|null, review_date?: string|null, expiry_date?: string|null, reviewer_ids: list<string>, establisher_ids: list<string>}  $input
     * @return array<string, mixed>
     */
    public function submit(User $user, string $draft, array $input): array
    {
        $submission = DB::table('sop_submissions')->where('drafter_id', $user->getKey())->where('draft_key', $draft);
        $existing = $submission->first();
        if ($existing !== null) {
            return $this->response($existing);
        }

        $settings = $this->settings($user->organization_id ?? $user->organization_code);
        abort_unless($settings === null || $settings['drafter_id'] === $user->getKey(), 403, 'Akun ini belum ditetapkan sebagai Drafter organisasi.');

        $reviewerIds = $input['reviewer_ids'];
        $establisherIds = $input['establisher_ids'];
        $people = $this->activeNames([...$reviewerIds, ...$establisherIds]);

        $errors = [];
        $requiredReviewers = $settings['reviewer_ids'] ?? [];
        $activeReviewers = array_intersect($requiredReviewers, array_keys($people));
        if (count($reviewerIds) !== count($requiredReviewers) || array_diff($reviewerIds, $activeReviewers) !== []) {
            $errors['reviewer_ids'] = 'Susun urutan seluruh Reviewer aktif yang ditetapkan untuk organisasi ini.';
        }
        $allowedEstablishers = array_intersect($settings['establisher_ids'] ?? [], array_keys($people));
        if (($settings !== null && $establisherIds === []) || array_diff($establisherIds, $allowedEstablishers) !== []) {
            $errors['establisher_ids'] = 'Pilih satu atau dua Establisher aktif yang ditetapkan untuk organisasi ini.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $snapshot = [
            'organization_code' => $user->organization_code,
            'drafter' => ['userId' => $user->getKey(), 'name' => $user->name],
            'reviewers' => array_map(fn (string $id, int $index): array => [
                'id' => 'reviewer-'.$id,
                'userId' => $id,
                'name' => $people[$id],
                'role' => 'Reviewer '.($index + 1),
            ], $reviewerIds, array_keys($reviewerIds)),
            'establishers' => array_map(fn (string $id): array => ['userId' => $id, 'name' => $people[$id]], $establisherIds),
            'metadata' => [
                'title' => $input['title'],
                'template' => $input['template'],
                'visibility' => $input['visibility'],
                'effective_date' => $input['effective_date'] ?? null,
                'review_date' => $input['review_date'] ?? null,
                'expiry_date' => $input['expiry_date'] ?? null,
            ],
        ];

        DB::table('sop_submissions')->insertOrIgnore([
            'drafter_id' => $user->getKey(),
            'draft_key' => $draft,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        return $this->response($submission->firstOrFail());
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function activeNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $names = User::query()->where('is_active', true)->whereKey($ids)->pluck('name', 'id')->all();

        return array_replace(array_intersect_key(array_flip($ids), $names), $names);
    }

    /** @return array<string, mixed> */
    private function response(stdClass $submission): array
    {
        return [
            'number' => 'SOP-'.str_pad((string) $submission->id, 6, '0', STR_PAD_LEFT),
            ...json_decode($submission->snapshot, true, flags: JSON_THROW_ON_ERROR),
        ];
    }
}
