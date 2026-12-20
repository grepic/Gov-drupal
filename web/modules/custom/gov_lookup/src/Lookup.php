<?php

declare(strict_types=1);
/**
 * Address lookup: which zone (pickup day, district, polling place) a street address is in.
 * Pure functions, shared with the Drupal module and mirrored in the Next.js frontend.
 */

namespace Drupal\gov_lookup;

/** Street ranges are lines like "Main St 100-499 even", "Elm Avenue" or "Oak Dr 1-99 odd". */
final class Lookup {

  private const WORDS = array(
    'street'    => 'st',
    'avenue'    => 'ave',
    'av'        => 'ave',
    'road'      => 'rd',
    'drive'     => 'dr',
    'boulevard' => 'blvd',
    'lane'      => 'ln',
    'court'     => 'ct',
    'place'     => 'pl',
    'circle'    => 'cir',
    'parkway'   => 'pkwy',
    'highway'   => 'hwy',
    'terrace'   => 'ter',
    'trail'     => 'trl',
    'north'     => 'n',
    'south'     => 's',
    'east'      => 'e',
    'west'      => 'w',
  );

  /** "N. Main Street" → "n main st". */
  public static function street( string $s ): string {
    $s     = strtolower( preg_replace( '/[^A-Za-z0-9 ]+/', ' ', $s ) );
    $words = array_filter( explode( ' ', $s ), 'strlen' );
    return implode( ' ', array_map( static fn( $w ) => self::WORDS[ $w ] ?? $w, $words ) );
  }

  /**
   * Splits "123 Main Street, Apt 4" into house number and street.
   *
   * @return array{0:int,1:string}|null
   */
  public static function address( string $address ): ?array {
    $first = trim( explode( ',', $address )[0] );
    if ( ! preg_match( '/^(\d{1,6})[A-Za-z]?\s+(.{2,80})$/', $first, $m ) ) {
      return null;
    }
    $street = self::street( preg_replace( '/\s+(apt|unit|suite|ste|#)\b.*$/i', '', $m[2] ) );
    return '' === $street ? null : array( (int) $m[1], $street );
  }

  /**
   * Parses a zone's street ranges.
   *
   * @return array<int,array{street:string,from:int,to:int,side:string}>
   */
  public static function ranges( string $text ): array {
    $out = array();
    foreach ( preg_split( '/\R/', $text ) as $line ) {
      $line = trim( $line );
      if ( '' === $line || ! preg_match( '/^(.+?)(?:\s+(\d+)\s*-\s*(\d+))?(?:\s+(odd|even))?$/i', $line, $m ) ) {
        continue;
      }
      $street = self::street( $m[1] );
      if ( '' === $street ) {
        continue;
      }
      $out[] = array(
        'street' => $street,
        'from'   => isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0,
        'to'     => isset( $m[3] ) && '' !== $m[3] ? (int) $m[3] : PHP_INT_MAX,
        'side'   => strtolower( $m[4] ?? '' ),
      );
    }
    return $out;
  }

  /** Whether a house number on a street falls in one of the ranges. */
  public static function matches( int $number, string $street, array $ranges ): bool {
    foreach ( $ranges as $r ) {
      if ( $r['street'] !== $street || $number < $r['from'] || $number > $r['to'] ) {
        continue;
      }
      if ( ( 'odd' === $r['side'] && 0 === $number % 2 ) || ( 'even' === $r['side'] && 1 === $number % 2 ) ) {
        continue;
      }
      return true;
    }
    return false;
  }
}
