<?php

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

class ImporterResolveDateTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function make_importer(): Flickr_Importer {
		$api = $this->createMock( Flickr_API::class );
		return new Flickr_Importer( $api, array() );
	}

	private function resolve( array $photo ): string {
		$method = new ReflectionMethod( Flickr_Importer::class, 'resolve_post_date' );
		$method->setAccessible( true );
		return $method->invoke( $this->make_importer(), $photo );
	}

	public function test_uses_taken_date_when_available(): void {
		$result = $this->resolve(
			array(
				'dates' => array(
					'taken'        => '2024-03-15 10:30:00',
					'takenunknown' => '0',
					'posted'       => '1710496200',
				),
			)
		);
		$this->assertSame( '2024-03-15 10:30:00', $result );
	}

	public function test_falls_back_to_posted_when_takenunknown(): void {
		Functions\expect( 'wp_date' )
			->once()
			->with( 'Y-m-d H:i:s', 1710496200 )
			->andReturn( '2024-03-15 12:00:00' );

		$result = $this->resolve(
			array(
				'dates' => array(
					'taken'        => '2024-03-15 10:30:00',
					'takenunknown' => '1',
					'posted'       => '1710496200',
				),
			)
		);
		$this->assertSame( '2024-03-15 12:00:00', $result );
	}

	public function test_falls_back_to_posted_when_granularity_nonzero(): void {
		Functions\expect( 'wp_date' )
			->once()
			->with( 'Y-m-d H:i:s', 1710496200 )
			->andReturn( '2024-03-15 12:00:00' );

		$result = $this->resolve(
			array(
				'dates' => array(
					'taken'            => '2024-01-01 00:00:00',
					'takenunknown'     => '0',
					'takengranularity' => '4',
					'posted'           => '1710496200',
				),
			)
		);
		$this->assertSame( '2024-03-15 12:00:00', $result );
	}

	public function test_rejects_taken_date_before_2000(): void {
		Functions\expect( 'wp_date' )
			->once()
			->with( 'Y-m-d H:i:s', 1710496200 )
			->andReturn( '2024-03-15 12:00:00' );

		$result = $this->resolve(
			array(
				'dates' => array(
					'taken'        => '1970-01-01 00:00:00',
					'takenunknown' => '0',
					'posted'       => '1710496200',
				),
			)
		);
		$this->assertSame( '2024-03-15 12:00:00', $result );
	}

	public function test_falls_back_to_current_time_when_no_dates(): void {
		Functions\expect( 'current_time' )
			->once()
			->with( 'mysql' )
			->andReturn( '2024-06-22 10:00:00' );

		$result = $this->resolve( array() );
		$this->assertSame( '2024-06-22 10:00:00', $result );
	}
}
