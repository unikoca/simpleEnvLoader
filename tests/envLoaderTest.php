<?php
	/*
	 * Copyright (c) 2026. uniko.ca
	 * Author : David Paquette
	 * Email : info@uniko.ca
	 * Version : 1.0.0
	 * created : $date
	 */
	
	declare( strict_types=1 );
	
	namespace uniko\Tests;
	
	use PHPUnit\Framework\TestCase;
	use RuntimeException;
	use uniko\envLoader;
	
	class EnvLoaderTest extends TestCase
	{
		private string $tmpDir;
		
		public function test_loads_base_env_file(): void
		{
			$this->write( '.env', "APP_NAME=MyApp\nAPP_VERSION=1.0.0\n" );
			
			$result = $this->loader()->load();
			
			$this->assertSame( 'MyApp', $result['env']['APP_NAME'] );
			$this->assertSame( '1.0.0', $result['env']['APP_VERSION'] );
		}
		
		public function test_throws_when_base_env_missing(): void
		{
			$this->expectException( RuntimeException::class );
			$this->loader()->load();
		}
		
		// ── Helpers ───────────────────────────────────────────────────────────────
		
		public function test_does_not_throw_when_overlay_missing(): void
		{
			$this->write( '.env', "APP_NAME=MyApp\n" );
			
			// dev.env is absent — should not throw
			$result = $this->loader()->load();
			
			$this->assertSame( 'MyApp', $result['env']['APP_NAME'] );
		}
		
		public function test_parses_plain_value(): void
		{
			$this->write( '.env', "DB_HOST=localhost\n" );
			$result = $this->loader()->load();
			$this->assertSame( 'localhost', $result['env']['DB_HOST'] );
		}
		
		// ── Base .env loading ─────────────────────────────────────────────────────
		
		public function test_parses_double_quoted_value(): void
		{
			$this->write( '.env', "DB_PASS=\"my secret\"\n" );
			$result = $this->loader()->load();
			$this->assertSame( 'my secret', $result['env']['DB_PASS'] );
		}
		
		public function test_parses_single_quoted_value(): void
		{
			$this->write( '.env', "DB_PASS='my secret'\n" );
			$result = $this->loader()->load();
			$this->assertSame( 'my secret', $result['env']['DB_PASS'] );
		}
		
		public function test_strips_inline_comment(): void
		{
			$this->write( '.env', "DB_PORT=3306 # default port\n" );
			$result = $this->loader()->load();
			$this->assertSame( '3306', $result['env']['DB_PORT'] );
		}
		
		// ── Parser ────────────────────────────────────────────────────────────────
		
		public function test_preserves_hash_inside_quotes(): void
		{
			$this->write( '.env', "DB_PASS=\"p#ssword\"\n" );
			$result = $this->loader()->load();
			$this->assertSame( 'p#ssword', $result['env']['DB_PASS'] );
		}
		
		public function test_strips_export_prefix(): void
		{
			$this->write( '.env', "export API_KEY=abc123\n" );
			$result = $this->loader()->load();
			$this->assertSame( 'abc123', $result['env']['API_KEY'] );
		}
		
		public function test_skips_comment_lines(): void
		{
			$this->write( '.env', "# this is a comment\nAPP_NAME=MyApp\n" );
			$result = $this->loader()->load();
			$this->assertArrayNotHasKey( '# this is a comment', $result['env'] );
			$this->assertSame( 'MyApp', $result['env']['APP_NAME'] );
		}
		
		public function test_skips_blank_lines(): void
		{
			$this->write( '.env', "\n\nAPP_NAME=MyApp\n\n" );
			$result = $this->loader()->load();
			$this->assertSame( 'MyApp', $result['env']['APP_NAME'] );
		}
		
		public function test_stores_empty_value(): void
		{
			$this->write( '.env', "EMPTY_KEY=\n" );
			$result = $this->loader()->load();
			$this->assertArrayHasKey( 'EMPTY_KEY', $result['env'] );
			$this->assertSame( '', $result['env']['EMPTY_KEY'] );
		}
		
		public function test_overlay_overwrites_base_value(): void
		{
			$this->write( '.env', "DB_HOST=localhost\n" );
			$this->write( 'dev.env', "DB_HOST=dev.db.local\n" );
			
			$result = $this->loader()->load();
			
			$this->assertSame( 'dev.db.local', $result['env']['DB_HOST'] );
		}
		
		public function test_overlay_adds_new_keys(): void
		{
			$this->write( '.env', "APP_NAME=MyApp\n" );
			$this->write( 'dev.env', "DEBUG=true\n" );
			
			$result = $this->loader()->load();
			
			$this->assertSame( 'MyApp', $result['env']['APP_NAME'] );
			$this->assertSame( 'true', $result['env']['DEBUG'] );
		}
		
		public function test_returns_mode_in_result(): void
		{
			$this->write( '.env', "APP_NAME=MyApp\n" );
			$result = $this->loader()->load();
			$this->assertContains( $result['mode'], [ EnvLoader::DEV, EnvLoader::PROD ] );
		}
		
		public function test_getMode_matches_result_mode(): void
		{
			$this->write( '.env', "APP_NAME=MyApp\n" );
			$loader = $this->loader();
			$result = $loader->load();
			$this->assertSame( $result['mode'], $loader->getMode() );
		}
		
		// ── Overlay ───────────────────────────────────────────────────────────────
		
		public function test_isDev_and_isProd_are_exclusive(): void
		{
			$this->write( '.env', "APP_NAME=MyApp\n" );
			$loader = $this->loader();
			$loader->load();
			$this->assertNotSame( $loader->isDev(), $loader->isProd() );
		}
		
		public function test_values_accessible_via_getenv(): void
		{
			$this->write( '.env', "MY_KEY=hello\n" );
			$this->loader()->load();
			$this->assertSame( 'hello', getenv( 'MY_KEY' ) );
		}
		
		// ── Mode ──────────────────────────────────────────────────────────────────
		
		public function test_unsetENV_clears_superglobals(): void
		{
			$this->write( '.env', "CLEANUP_KEY=yes\n" );
			$this->loader()->load( unsetENV : TRUE );
			
			$this->assertArrayNotHasKey( 'CLEANUP_KEY', $_ENV );
			$this->assertArrayNotHasKey( 'CLEANUP_KEY', $_SERVER );
			$this->assertFalse( getenv( 'CLEANUP_KEY' ) );
		}
		
		public function test_unsetENV_false_keeps_superglobals(): void
		{
			$this->write( '.env', "KEEP_KEY=yes\n" );
			$this->loader()->load( unsetENV : FALSE );
			
			$this->assertArrayHasKey( 'KEEP_KEY', $_ENV );
		}
		
		public function test_setReplace_substitutes_placeholder(): void
		{
			$this->write( '.env', "APP_URL=https://{{DOMAIN}}/app\n" );
			
			$result = $this->loader()
				->setReplace( [ '{{DOMAIN}}' => 'example.com' ] )
				->load();
			
			$this->assertSame( 'https://example.com/app', $result['env']['APP_URL'] );
		}
		
		// ── getenv() / putenv() ───────────────────────────────────────────────────
		
		public function test_setReplace_is_chainable(): void
		{
			$this->write( '.env', "APP_NAME=MyApp\n" );
			$loader = $this->loader();
			$this->assertSame( $loader, $loader->setReplace( [] ) );
		}
		
		// ── unsetENV ──────────────────────────────────────────────────────────────
		
		public function test_setReplace_empty_array_changes_nothing(): void
		{
			$this->write( '.env', "APP_NAME=MyApp\n" );
			$result = $this->loader()->setReplace( [] )->load();
			$this->assertSame( 'MyApp', $result['env']['APP_NAME'] );
		}
		
		public function test_defines_MODE_constant(): void
		{
			$this->write( '.env', "APP_NAME=MyApp\n" );
			$this->loader()->load();
			$this->assertTrue( defined( 'MODE' ) );
			$this->assertContains( MODE, [ 'dev', 'prod' ] );
		}
		
		// ── setReplace ────────────────────────────────────────────────────────────
		
		public function test_defines_ISDEV_and_ISPROD_constants(): void
		{
			$this->write( '.env', "APP_NAME=MyApp\n" );
			$this->loader()->load();
			$this->assertTrue( defined( 'ISDEV' ) );
			$this->assertTrue( defined( 'ISPROD' ) );
			$this->assertNotSame( ISDEV, ISPROD );
		}
		
		
		protected function setUp(): void
		{
			// Create a fresh temp directory for each test
			$this->tmpDir = sys_get_temp_dir() . '/envloader_test_' . uniqid();
			mkdir( $this->tmpDir );
		}
		
		protected function tearDown(): void
		{
			$this->deleteDir( $this->tmpDir );
			
			$_ENV = [];
			$_SERVER = array_filter( $_SERVER, fn( $k ) => !ctype_upper( $k ), ARRAY_FILTER_USE_KEY );
		}
		
		private function deleteDir( string $dir ): void
		{
			if ( !is_dir( $dir ) ) {
				return;
			}
			foreach ( scandir( $dir ) as $item ) {
				if ( $item === '.' || $item === '..' ) {
					continue;
				}
				$path = $dir . DIRECTORY_SEPARATOR . $item;
				is_dir( $path ) ? $this->deleteDir( $path ) : unlink( $path );
			}
			rmdir( $dir );
		}
		
		// ── Constants ─────────────────────────────────────────────────────────────
		
		private function write( string $filename, string $content ): void
		{
			file_put_contents( $this->tmpDir . '/' . $filename, $content );
		}
		
		private function loader(): EnvLoader
		{
			return new EnvLoader( $this->tmpDir );
		}
	}




