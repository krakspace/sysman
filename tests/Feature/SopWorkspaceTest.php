<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SopWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->authenticateSuperAdmin();
    }

    public function test_draf_sop_starts_with_saved_drafts_and_keeps_submission_in_the_editor(): void
    {
        $response = $this->get(route('pengelolaan.draf-sop'));

        $response->assertOk()
            ->assertSee('data-page-mode="draft"', false)
            ->assertSeeHtmlInOrder([
                'id="draftListView"',
                'Draf SOP</h1>',
                'id="newDraftBtn"',
                'Draf tersimpan',
                'id="draftList"',
                'id="draftEditorView" hidden',
                'id="backToDrafts"',
                'Formulir SOP',
                'id="fields"',
                'id="submitSopBtn"',
                'Pratinjau PDF',
                'id="paper"',
            ])
            ->assertDontSee('id="saveDraftBtn"', false)
            ->assertDontSee('id="draftHistory"', false)
            ->assertDontSee('id="draftBackups"', false)
            ->assertSee(asset('modul-sop-pdf/blade-sop.css'), false)
            ->assertSee(asset('modul-sop-pdf/blade-sop.js'), false);
    }

    public function test_dalam_pengajuan_renders_reviewer_statuses_and_pdf_preview_without_a_draft_shortcut(): void
    {
        $response = $this->get(route('pengelolaan.dalam-pengajuan'));

        $response->assertOk()
            ->assertSee('data-page-mode="in_review"', false)
            ->assertDontSee('id="fields"', false)
            ->assertDontSee('id="paper"', false)
            ->assertDontSeeText('Buka Draf SOP')
            ->assertSeeHtmlInOrder([
                '<h1>Dalam Pengajuan</h1>',
                'Daftar SOP Dalam Pengajuan',
                'id="reviewSearchInput"',
                'id="reviewListBody"',
                'id="reviewStatusIcons"',
                'id="large"',
                'id="modalDownloadPdfBtn"',
                'id="pdfViewer"',
            ]);
    }

    public function test_perlu_revisi_has_an_editor_modal_with_reviewer_notes_and_submission(): void
    {
        $response = $this->get(route('pengelolaan.perlu-revisi'));

        $response->assertOk()
            ->assertSee('data-page-mode="needs_revision"', false)
            ->assertDontSeeText('Buka Draf SOP')
            ->assertSeeHtmlInOrder([
                '<h1>Perlu Revisi</h1>',
                'Daftar SOP Perlu Revisi',
                'id="revisionSearchInput"',
                'id="revisionListBody"',
                '<dialog id="revisionEditor"',
                'id="revisionEditorNote"',
                'id="fields"',
                'Ajukan revisi',
                'id="paper"',
                'id="large"',
                'id="pdfViewer"',
            ]);
    }
}
