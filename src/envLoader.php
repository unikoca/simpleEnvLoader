<?php
	
	/*
	 * Copyright (c) 2026. uniko.ca
	 * Author: David Paquette
	 * Email: info@uniko.ca
	 * Version: 1.0.0
	 * created: 2026-03-17
	 */
	
	declare( strict_types=1 );
	
	namespace uniko;
	
	use RuntimeException;
	
	class envLoader
	{
		public const DEV  = 'dev';
		public const PROD = 'prod';
		private string $path;
		private string $mode;
		private array  $replace;
		
		/**
		 * Constructs a new instance and initializes the configuration path and mode.
		 *
		 * @param string $path The path to the configuration directory. Trailing directory separators are removed.
		 * @return void
		 */
		public function __construct( string $path )
		{
			$this->path = rtrim( $path, DIRECTORY_SEPARATOR );
			$this->mode = $this->detectMode();
			$this->replace = [];
		}
		
		/**
		 * Loads environment configuration files and optionally unsets environment variables.
		 *
		 * @param bool $unsetENV Determines whether to unset loaded environment variables after processing. Defaults to FALSE.
		 * @return array Returns an associative array containing the current mode and the environment variables.
		 * @throws RuntimeException If loading environment configuration files fails.
		 */
		public function load( bool $unsetENV = FALSE ): array
		{
			try {
				
				$this->loadFile( '.env', required : TRUE );
				
				$overlay = $this->mode === self::PROD ? 'prod.env' : 'dev.env';
				$this->loadFile( $overlay, required : FALSE );
				
				if ( $this->replace !== [] ) {
					$_ENV = $this->replaceENVValues();
				}
				
				$this->setDefined( $this->mode, $_ENV );
				if ( $unsetENV ) {
					$this->unsetSERVER();
					$this->unsetPutENV();
					$this->unsetENV();
				}
				
				return [
					'mode' => $this->mode,
					'env'  => $_ENV,
				];
				
			} catch ( RuntimeException $e ) {
				throw new RuntimeException( 'Failed to load environment configuration files.', previous : $e );
			}
		}
		
		/**
		 * Retrieves the current mode of the application.
		 *
		 * @return string The mode of the application.
		 */
		public function getMode(): string { return $this->mode; }
		
		/**
		 * Determines if the current environment mode is set to development.
		 *
		 * @return bool True if the mode is development, otherwise false.
		 */
		public function isDev(): bool { return $this->mode === self::DEV; }
		
		/**
		 * Determines if the current mode is set to production.
		 *
		 * @return bool True if the mode is production, false otherwise.
		 */
		public function isProd(): bool { return $this->mode === self::PROD; }
		
		/**
		 * Sets the replacement value for environment variables.
		 *
		 * @param array $replace An associative array of replacement values where the keys represent the environment variable names and the values represent their replacements.
		 * @return static Returns the current instance for method chaining.
		 */
		public function setReplace( array $replace ): static
		{
			$this->replace = $replace;
			return $this;
		}
		
		/**
		 * Replaces specified environment variable placeholders with their corresponding values in the environment variables array.
		 *
		 * @return array|string The modified environment variables array, or the unchanged environment variables if no replacements are made.
		 */
		public function replaceENVValues(): array|string
		{
			if ( !empty( $this->replace ) ) {
				foreach ( $this->replace as $key => $value ) {
					$_ENV = str_ireplace( $key, $value, $_ENV );
				}
			}
			
			return $_ENV;
		}
		
		public function getDefinedConstants(): array
		{
			return (array)get_defined_constants( TRUE )['user'];
		}
		
		// -------------------------------------------------------------------------
		// -------------------------------------------------------------------------
		// -------------------------------------------------------------------------
		
		/**
		 * Determines the application mode (development or production) based on the server hostname or environment variables.
		 *
		 * @return string The detected mode, either `self::DEV` for development or `self::PROD` for production.
		 */
		private function detectMode(): string
		{
			$host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
			
			if ( $host === '' ) {
				return getenv( 'APP_MODE' ) === self::PROD ? self::PROD : self::DEV;
			}
			
			$hostname = strtolower( explode( ':', $host )[0] );
			
			foreach ( [ 'localhost', '127.0.0.1', '::1', '.local', '.test', '.dev', '.localhost' ] as $pattern ) {
				if ( $hostname === $pattern || str_ends_with( $hostname, $pattern ) ) {
					return self::DEV;
				}
			}
			
			return self::PROD;
		}
		
		/**
		 * Loads and processes the specified environment configuration file.
		 *
		 * @param string $filename The name of the environment file to load.
		 * @param bool $required Indicates whether the file is required. If true, an exception is thrown if the file is not found.
		 * @return void True if the file was successfully loaded, or false if the file was not found and not required.
		 * @throws RuntimeException If the file is required but not found.
		 */
		private function loadFile( string $filename, bool $required ): void
		{
			$fullPath = $this->path . DIRECTORY_SEPARATOR . $filename;
			
			if ( !file_exists( $fullPath ) ) {
				if ( $required ) {
					throw new RuntimeException( "Required env file not found: $fullPath" );
				}
				return;
			}
			
			foreach ( $this->parse( $fullPath ) as $key => $value ) {
				// putenv so getenv() works too; only overwrite existing keys
				putenv( "$key=$value" );
				$_ENV[$key] = $value;
				$_SERVER[$key] = $value;
			}
		}
		
		/**
		 * Parses a file to extract key-value pairs from its content, typically in an environment variable format.
		 *
		 * @param string $filePath The full path to the file to parse.
		 * @return array An associative array containing the parsed key-value pairs.
		 */
		private function parse( string $filePath ): array
		{
			$vars = [];
			$lines = file( $filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
			
			foreach ( $lines as $line ) {
				$line = trim( $line );
				
				// Skip comments and blank lines
				if ( $line === '' || str_starts_with( $line, '#' ) ) {
					continue;
				}
				
				// Strip optional leading "export"
				if ( str_starts_with( $line, 'export ' ) ) {
					$line = ltrim( substr( $line, 7 ) );
				}
				
				if ( !str_contains( $line, '=' ) ) {
					continue;
				}
				
				[ $key, $rawValue ] = explode( '=', $line, 2 );
				
				$key = trim( $key );
				$rawValue = trim( $rawValue );
				
				// Strip inline comments outside quotes
				$value = $this->stripInlineComment( $rawValue );
				
				// Strip surrounding quotes
				$value = $this->unquote( $value );
				
				if ( $key !== '' ) {
					$vars[$key] = $value;
				}
			}
			
			return $vars;
		}
		
		/**
		 * Removes inline comments from the provided string, unless the string begins with a quote.
		 *
		 * @param string $value The string from which to remove inline comments.
		 * @return string The string with inline comments removed, or the original string if no comments exist.
		 */
		private function stripInlineComment( string $value ): string
		{
			// If value starts with a quote, only strip comment after the closing quote
			if ( str_starts_with( $value, '"' ) || str_starts_with( $value, "'" ) ) {
				return $value;
			}
			
			$pos = strpos( $value, ' #' );
			return $pos !== FALSE ? rtrim( substr( $value, 0, $pos ) ) : $value;
		}
		
		/**
		 * Removes surrounding quotes from a string if both the first and last characters are matching quotes.
		 *
		 * @param string $value The input string potentially wrapped in matching quotes.
		 * @return string The input string with surrounding quotes removed, or the original string if no matching quotes are present.
		 */
		private function unquote( string $value ): string
		{
			if ( strlen( $value ) >= 2 ) {
				$first = $value[0];
				$last = $value[-1];
				
				if ( ( $first === '"' && $last === '"' ) || ( $first === "'" && $last === "'" ) ) {
					return substr( $value, 1, -1 );
				}
			}
			
			return $value;
		}
		
		/**
		 * Clears all environment variables by resetting the $_ENV superglobal array.
		 *
		 * @return void
		 */
		private function unsetENV(): void
		{
			$_ENV = [];
		}
		
		/**
		 * Removes all keys from the $_SERVER array that also exist in the $_ENV array.
		 *
		 * @return void
		 */
		private function unsetSERVER(): void
		{
			$keys = array_keys( $_ENV );
			foreach ( $keys as $key ) {
				if ( array_key_exists( $key, $_SERVER ) ) {
					unset( $_SERVER[$key] );
				}
			}
		}
		
		/**
		 * Clears environment variables for all keys present in the $_ENV array by using the putenv function.
		 *
		 * @return void
		 */
		private function unsetPutENV(): void
		{
			foreach ( array_keys( $_ENV ) as $key ) {
				putenv( $key );
			}
		}
		
		/**
		 * Defines constants for the application mode and environment variables.
		 *
		 * @param string $mode The current application mode, typically 'DEV' or 'PROD'.
		 * @param array $env
		 * @return void
		 */
		private function setDefined( string $mode, array $env ): void
		{
			if ( !defined( 'MODE' ) ) {
				define( 'MODE', strtolower( $this->getMode() ) );
			}
			if ( !defined( 'ISDEV' ) ) {
				define( 'ISDEV', MODE === 'dev' );
			}
			if ( !defined( 'ISPROD' ) ) {
				define( 'ISPROD', MODE === 'prod' );
			}
			
			foreach ( $env as $key => $value ) {
				if ( !defined( strtoupper( trim( $key ) ) ) ) {
					define( strtoupper( $key ), $value );
				}
			}
		}
		
	}
	
	//-- ---------------------------------------------------------------------------------------------------------------
	//-- ---------------------------------------------------------------------------------------------------------------
	//-- ---- end of script --------------------------------------------------------------------------------------------
	//-- ---------------------------------------------------------------------------------------------------------------
	//-- ---------------------------------------------------------------------------------------------------------------