<?php

use PHPUnit\Framework\TestCase;

class ImporterDescriptionToBlocksTest extends TestCase {

	private function convert( string $description ): string {
		$api    = $this->createMock( Flickr_API::class );
		$method = new ReflectionMethod( Flickr_Importer::class, 'description_to_blocks' );
		$method->setAccessible( true );
		return $method->invoke( new Flickr_Importer( $api, array() ), $description );
	}

	public function test_empty_description_returns_empty_string(): void {
		$this->assertSame( '', $this->convert( "  \n " ) );
	}

	public function test_wraps_text_in_paragraph_block(): void {
		$this->assertSame(
			"<!-- wp:paragraph -->\n<p>Balliol College</p>\n<!-- /wp:paragraph -->",
			$this->convert( 'Balliol College' )
		);
	}

	public function test_blank_lines_split_paragraphs_and_single_newlines_become_br(): void {
		$result = $this->convert( "One\nTwo\r\n\r\nThree" );
		$this->assertSame(
			"<!-- wp:paragraph -->\n<p>One<br>\nTwo</p>\n<!-- /wp:paragraph -->\n\n"
			. "<!-- wp:paragraph -->\n<p>Three</p>\n<!-- /wp:paragraph -->",
			$result
		);
	}

	public function test_block_level_html_goes_in_html_block(): void {
		$this->assertSame(
			"<!-- wp:html -->\n<ul><li>a</li></ul>\n<!-- /wp:html -->",
			$this->convert( '<ul><li>a</li></ul>' )
		);
	}

	public function test_inline_html_stays_in_paragraph(): void {
		$this->assertSame(
			"<!-- wp:paragraph -->\n<p><a href=\"https://example.com\">link</a></p>\n<!-- /wp:paragraph -->",
			$this->convert( '<a href="https://example.com">link</a>' )
		);
	}
}
