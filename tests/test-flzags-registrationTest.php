<?php
/**
 * WordPress-Integrationstests für den öffentlichen AG-Anmeldepfad.
 *
 * @package Flz_ags
 */

class FLZAGS_Registration_Test extends WP_UnitTestCase {

	private FLZAGS_Course $course;
	private FLZAGS_Slot $slot;

	public function set_up(): void {
		parent::set_up();
		FLZAGS_Registration::truncate_table();
		FLZAGS_Slot::truncate_table();
		FLZAGS_Course::truncate_table();

		$this->course = new FLZAGS_Course(
			array(
				'school_year'       => '2026/2027',
				'title'             => 'Test AG',
				'slug'              => 'test-ag',
				'category'          => 'Technik',
				'allowed_grades'    => '7,8',
				'is_active'         => 1,
				'is_visible'        => 1,
				'registration_open' => 1,
				'created_at'        => '2026-01-01 10:00:00',
				'updated_at'        => '2026-01-01 10:00:00',
			)
		);
		$this->course->save();

		$this->slot = $this->create_slot( array( 'max_participants' => 2 ) );
	}

	public function tear_down(): void {
		FLZAGS_Registration::truncate_table();
		FLZAGS_Slot::truncate_table();
		FLZAGS_Course::truncate_table();
		parent::tear_down();
	}

	private function create_slot( array $overrides = array() ): FLZAGS_Slot {
		$slot = new FLZAGS_Slot(
			array_merge(
				array(
					'course_id'        => (int) $this->course->id,
					'school_year'      => '2026/2027',
					'weekday'          => 2,
					'start_time'       => '14:30',
					'end_time'         => '16:00',
					'room'             => 'A 101',
					'max_participants' => 2,
					'is_active'        => 1,
					'sort_order'       => 1,
					'created_at'       => '2026-01-01 10:00:00',
					'updated_at'       => '2026-01-01 10:00:00',
				),
				$overrides
			)
		);
		$slot->save();

		return $slot;
	}

	/** @return array<string,mixed> */
	private function persist( array $input_overrides = array() ): array {
		$input = array_merge(
			array(
				'class_name'    => '8.1',
				'first_name'    => 'Max',
				'last_name'     => 'Muster',
				'student_email' => 'max@example.org',
				'slot_id'       => (int) $this->slot->id,
				'consent'       => 1,
			),
			$input_overrides
		);

		$method = new ReflectionMethod( FLZAGS_Frontend::class, 'persist_frontend_registration' );
		$method->setAccessible( true );

		return $method->invoke( FLZAGS_Plugin::instance()->frontend(), '2026/2027', (int) $this->course->id, $input );
	}

	public function test_erfolgreiche_anmeldung_legt_aktive_registrierung_an(): void {
		$result = $this->persist();

		$this->assertTrue( $result['success'] );
		$this->assertInstanceOf( FLZAGS_Registration::class, $result['registration'] );
		$this->assertSame( 'active', $result['registration']->status );
		$this->assertSame( 1, (int) $result['registration']->consent_privacy );
		$this->assertNotEmpty( $result['registration']->activation_token );
		$this->assertSame( 1, FLZAGS_Registration::count_by( array( 'status' => 'active' ) ) );
	}

	public function test_doppelte_aktive_anmeldung_im_selben_schuljahr_wird_abgelehnt(): void {
		$first = $this->persist();
		$this->assertTrue( $first['success'] );

		$second = $this->persist( array( 'student_email' => 'andere@example.org' ) );

		$this->assertFalse( $second['success'] );
		$this->assertStringContainsString( 'bereits eine aktive AG-Anmeldung', implode( ' ', $second['messages'] ) );
		$this->assertSame( 1, FLZAGS_Registration::count_by( array( 'status' => 'active' ) ) );
	}

	public function test_volle_kapazitaet_wird_abgelehnt(): void {
		$this->assertTrue( $this->persist( array( 'first_name' => 'Eins' ) )['success'] );
		$this->assertTrue( $this->persist( array( 'first_name' => 'Zwei', 'last_name' => 'Zweit' ) )['success'] );

		$third = $this->persist( array( 'first_name' => 'Drei', 'last_name' => 'Dritt' ) );

		$this->assertFalse( $third['success'] );
		$this->assertStringContainsString( 'ausgebucht', implode( ' ', $third['messages'] ) );
		$this->assertSame( 2, FLZAGS_Registration::count_by( array( 'status' => 'active' ) ) );
	}

	public function test_nicht_zugelassener_jahrgang_wird_abgelehnt(): void {
		$result = $this->persist( array( 'class_name' => '9.1' ) );

		$this->assertFalse( $result['success'] );
		$this->assertStringContainsString( 'Jahrgang', implode( ' ', $result['messages'] ) );
		$this->assertSame( 0, FLZAGS_Registration::count_by() );
	}

	public function test_inaktiver_slot_wird_abgelehnt(): void {
		$slot = $this->create_slot( array( 'is_active' => 0, 'max_participants' => 5 ) );

		$result = $this->persist( array( 'slot_id' => (int) $slot->id ) );

		$this->assertFalse( $result['success'] );
		$this->assertStringContainsString( 'nicht verfügbar', implode( ' ', $result['messages'] ) );
	}

	public function test_kapazitaetspruefung_wirft_bei_vollem_slot(): void {
		$this->assertTrue( $this->persist( array( 'first_name' => 'Eins' ) )['success'] );
		$this->assertTrue( $this->persist( array( 'first_name' => 'Zwei', 'last_name' => 'Zweit' ) )['success'] );

		$slot = FLZAGS_Slot::find_with_course( (int) $this->slot->id, true );

		$this->expectException( UnexpectedValueException::class );
		flzags_assert_slot_capacity_available( $slot );
	}

	public function test_kapazitaetspruefung_akzeptiert_unbegrenzten_slot(): void {
		$slot = $this->create_slot( array( 'max_participants' => 0 ) );
		$loaded = FLZAGS_Slot::find_with_course( (int) $slot->id, true );

		flzags_assert_slot_capacity_available( $loaded );
		$this->assertTrue( true );
	}
}
