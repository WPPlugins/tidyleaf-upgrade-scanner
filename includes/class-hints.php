<?php
/**
 * Plain-English fix hints for PHPCompatibility findings.
 *
 * @package TLPCC
 */

namespace TLPCC;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a sniff code into advice a site owner can act on.
 */
final class Hints {

	/**
	 * Hint for a sniff source such as PHPCompatibility.FunctionUse.RemovedFunctions.eachDeprecatedRemoved.
	 *
	 * @param string $source Sniff source code.
	 * @return string
	 */
	public static function for_source( $source ) {
		$parts = explode( '.', $source );
		$sniff = isset( $parts[2] ) ? $parts[2] : '';
		$code  = isset( $parts[3] ) ? $parts[3] : '';
		$hints = self::by_sniff();
		if ( isset( $hints[ $sniff ] ) ) {
			return $hints[ $sniff ];
		}
		if ( false !== stripos( $code, 'Removed' ) ) {
			return __( 'This code uses something the chosen PHP version no longer has, so it fails when it runs. The message above names the replacement where one exists.', 'tidyleaf-upgrade-scanner' );
		}
		if ( false !== stripos( $code, 'Deprecated' ) ) {
			return __( 'Still works on the chosen PHP version but logs a deprecation notice, and will break in a later PHP release. Worth fixing, not urgent.', 'tidyleaf-upgrade-scanner' );
		}
		return __( 'Behaviour differs on the chosen PHP version. Read the message above and test this part of the site on a staging copy.', 'tidyleaf-upgrade-scanner' );
	}

	/**
	 * Advice for the whole component, shown once above its findings.
	 *
	 * @param array $component Component data with 'update' and 'type'.
	 * @return string
	 */
	public static function for_component( array $component ) {
		if ( ! empty( $component['update'] ) ) {
			/* translators: %s: version number of the available update. */
			return sprintf( __( 'Version %s is available. Update first, then scan again: many of these findings are usually already fixed.', 'tidyleaf-upgrade-scanner' ), $component['update'] );
		}
		return __( 'No update is waiting. Send these findings to the author (the CSV report is made for that), or look for a maintained alternative. If this is your own code, each line below says what to change.', 'tidyleaf-upgrade-scanner' );
	}

	/**
	 * Hints keyed by sniff name.
	 *
	 * @return array<string, string>
	 */
	private static function by_sniff() {
		return array(
			'RemovedFunctions'                     => __( 'This PHP function is deprecated or gone. The message names its replacement; the call has to be rewritten to use it.', 'tidyleaf-upgrade-scanner' ),
			'RemovedCurlyBraceArrayAccess'         => __( 'Old $value{0} style access. Since PHP 8.0 this is a syntax error that stops the whole file from loading, which can take the site down. Fix: use square brackets, $value[0].', 'tidyleaf-upgrade-scanner' ),
			'RemovedImplicitlyNullableParam'       => __( 'A typed parameter defaults to null without a "?" in its type. Fix: write ?string $x = null instead of string $x = null. Only a notice on PHP 8.4.', 'tidyleaf-upgrade-scanner' ),
			'RemovedDollarBraceStringEmbeds'       => __( 'Inside a string, write {$var} instead of ${var}. Only a notice since PHP 8.2.', 'tidyleaf-upgrade-scanner' ),
			'RemovedExtensions'                    => __( 'Uses a PHP extension that is deprecated or no longer ships with PHP (such as mysql_, ereg or mcrypt). Once removed, any call not guarded by function_exists() is a fatal error.', 'tidyleaf-upgrade-scanner' ),
			'RemovedConstants'                     => __( 'Uses a PHP constant that is deprecated or removed. A deprecated one still works for now; a removed one is a fatal error since PHP 8.0. Use the replacement the message names, or drop it.', 'tidyleaf-upgrade-scanner' ),
			'RemovedPCREModifiers'                 => __( 'The /e regex modifier was removed. Fix: rewrite the preg_replace() call as preg_replace_callback().', 'tidyleaf-upgrade-scanner' ),
			'RemovedIniDirectives'                 => __( 'Reads or sets a php.ini setting that PHP no longer has. Usually harmless, but code relying on it may behave differently.', 'tidyleaf-upgrade-scanner' ),
			'RemovedPHP4StyleConstructors'         => __( 'A constructor named after its class (PHP 4 style). Since PHP 8.0 it no longer runs as a constructor. Fix: rename it to __construct().', 'tidyleaf-upgrade-scanner' ),
			'ForbiddenThisUseContexts'             => __( 'Uses $this where there is no object. This is a fatal error on modern PHP.', 'tidyleaf-upgrade-scanner' ),
			'ArgumentFunctionsReportCurrentValue'  => __( 'func_get_args() and similar now return the current value of a parameter, not the value passed in. Only matters if the function changes the parameter before reading it; often harmless.', 'tidyleaf-upgrade-scanner' ),
			'RemovedTernaryAssociativity'          => __( 'Nested ternaries without parentheses are a fatal error since PHP 8.0. Fix: add parentheses around the inner ternary.', 'tidyleaf-upgrade-scanner' ),
			'ChangedConcatOperatorPrecedence'      => __( 'Mixes . with + or - without parentheses; PHP 8 evaluates it in a different order. Fix: add parentheses to make the intended order explicit.', 'tidyleaf-upgrade-scanner' ),
			'RemovedTriggerErrorLevel'             => __( 'trigger_error() with E_USER_ERROR is deprecated since PHP 8.4. Fix: throw an exception or call exit() instead.', 'tidyleaf-upgrade-scanner' ),
			'RemovedOptionalBeforeRequiredParam'   => __( 'An optional parameter comes before a required one. PHP ignores its default value and logs a notice. Fix: remove the default or reorder the parameters.', 'tidyleaf-upgrade-scanner' ),
			'RemovedImplodeFlexibleParamOrder'     => __( 'implode() is called with its arguments in the old order. Since PHP 8.0 this is a fatal error. Fix: put the separator first, implode( $glue, $array ).', 'tidyleaf-upgrade-scanner' ),
			'ForbiddenNames'                       => __( 'Uses a name that is now a reserved word (for example match, enum or readonly). The file stops loading. Fix: rename the function, class or constant.', 'tidyleaf-upgrade-scanner' ),
			'ReservedNames'                        => __( 'Uses a name that is now reserved by PHP. Fix: rename it.', 'tidyleaf-upgrade-scanner' ),
			'RemovedPredefinedGlobalVariables'     => __( 'Reads a predefined variable PHP no longer sets (such as $php_errormsg or $HTTP_RAW_POST_DATA). Fix: use error_get_last() or file_get_contents( \'php://input\' ).', 'tidyleaf-upgrade-scanner' ),
			'RemovedTypeCasts'                     => __( 'Uses a removed type cast such as (unset) or (real). Fix: use null or (float).', 'tidyleaf-upgrade-scanner' ),
			'RemovedNewReference'                  => __( 'Assigns new by reference (=& new). Fix: drop the &.', 'tidyleaf-upgrade-scanner' ),
			'RemovedMagicAutoload'                 => __( 'Defines __autoload(), which PHP no longer calls. Fix: register the loader with spl_autoload_register().', 'tidyleaf-upgrade-scanner' ),
			'RemovedLanguageConstructs'            => __( 'Uses a language construct PHP removed. The file may stop loading. The message names the replacement.', 'tidyleaf-upgrade-scanner' ),
			'RemovedGetDefinedFunctionsExcludeDisabledFalse' => __( 'Passes a value PHP no longer accepts to get_defined_functions(). Fix: call it without the argument.', 'tidyleaf-upgrade-scanner' ),
			'NewMagicMethods'                      => __( 'Defines a method whose name PHP now treats as special. Check that it does what PHP expects.', 'tidyleaf-upgrade-scanner' ),
			'RemovedCallingDestructAfterConstructorExit' => __( 'Relies on the destructor running after exit() in the constructor, which PHP 8 no longer does. Move that cleanup out of the destructor.', 'tidyleaf-upgrade-scanner' ),
			'ChangedIntToBoolParamType'            => __( 'A parameter that used to take a number now takes true or false. Fix: pass a boolean.', 'tidyleaf-upgrade-scanner' ),
			'RemovedNonCryptoHash'                 => __( 'Uses a hash algorithm PHP removed from this function. Fix: pick a supported algorithm.', 'tidyleaf-upgrade-scanner' ),
		);
	}
}
