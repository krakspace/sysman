<?php

namespace Tests\Feature\Sop;

use Dom\HTMLDocument;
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
            ->assertSee('id="submissionDialog"', false)
            ->assertSeeText('Pilih Reviewer dan Establisher')
            ->assertDontSee('id="saveDraftBtn"', false)
            ->assertDontSee('id="draftHistory"', false)
            ->assertDontSee('id="draftBackups"', false)
            ->assertSee(asset('modul-sop-pdf/blade-sop.css'), false)
            ->assertSee(asset('modul-sop-pdf/blade-sop.js'), false);

        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $this->assertNotNull($document->querySelector('#submissionForm select[name="reviewers"][multiple][required][data-limit="3"]'));
        $this->assertNotNull($document->querySelector('#submissionForm select[name="establishers"][multiple][required][data-limit="2"]'));
        $this->assertNotNull($document->querySelector('#submissionForm input[name="visibility"][type="hidden"][value="Public"]'));
        $this->assertNotNull($document->querySelector('#submissionForm input[data-private-visibility][type="checkbox"]:not([checked])'));
    }

    public function test_dalam_pengajuan_renders_reviewer_statuses_and_pdf_preview_without_a_draft_shortcut(): void
    {
        $response = $this->get(route('pengelolaan.dalam-pengajuan'));

        $response->assertOk()
            ->assertSee('data-page-mode="submissions"', false)
            ->assertDontSee('id="fields"', false)
            ->assertDontSee('id="paper"', false)
            ->assertDontSeeText('Buka Draf SOP')
            ->assertSeeHtmlInOrder([
                '>Dalam Pengajuan</h1>',
                'Daftar SOP Dalam Pengajuan',
                'id="reviewSearchInput"',
                'id="reviewListBody"',
                'id="large"',
                'id="modalDownloadPdfBtn"',
                'id="pdfViewer"',
                'id="sopActionConfirmation"',
            ]);
    }

    public function test_old_revision_page_redirects_to_submissions(): void
    {
        $this->get(route('pengelolaan.perlu-revisi'))
            ->assertRedirect(route('pengelolaan.dalam-pengajuan'));
    }
}
