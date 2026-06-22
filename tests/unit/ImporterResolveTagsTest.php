<?php

use Brain\Monkey;
use PHPUnit\Framework\TestCase;

class ImporterResolveTagsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function resolve( array $photo, array $options = array() ): array {
		$api    = $this->createMock( Flickr_API::class );
		$method = new ReflectionMethod( Flickr_Importer::class, 'resolve_tags' );
		$method->setAccessible( true );
		return $method->invoke( new Flickr_Importer( $api, $options ), $photo );
	}

	public function test_returns_flickr_tag_raw_values(): void {
		$result = $this->resolve( array(
			'tags' => array(
				'tag' => array(
					array( 'raw' => 'landscape', 'machine_tag' => 0 ),
					array( 'raw' => 'black and white', 'machine_tag' => 0 ),
				),
			),
		) );
		$this->assertSame( array( 'landscape', 'black and white' ), $result );
	}

	public function test_excludes_machine_tags(): void {
		$result = $this->resolve( array(
			'tags' => array(
				'tag' => array(
					array( 'raw' => 'geo:lat=51.5', 'machine_tag' => 1 ),
					array( 'raw' => 'landscape', 'machine_tag' => 0 ),
				),
			),
		) );
		$this->assertSame( array( 'landscape' ), $result );
	}

	public function test_appends_wp_tag_from_options(): void {
		$result = $this->resolve(
			array(
				'tags' => array(
					'tag' => array(
						array( 'raw' => 'landscape', 'machine_tag' => 0 ),
					),
				),
			),
			array( 'wp_tag' => 'photography' )
		);
		$this->assertSame( array( 'landscape', 'photography' ), $result );
	}

	public function test_deduplicates_when_wp_tag_matches_flickr_tag(): void {
		$result = $this->resolve(
			array(
				'tags' => array(
					'tag' => array(
						array( 'raw' => 'photography', 'machine_tag' => 0 ),
					),
				),
			),
			array( 'wp_tag' => 'photography' )
		);
		$this->assertSame( array( 'photography' ), $result );
	}

	public function test_returns_empty_array_when_no_tags(): void {
		$result = $this->resolve( array() );
		$this->assertSame( array(), $result );
	}
}
