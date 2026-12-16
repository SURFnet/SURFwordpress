<?php

namespace SURF;

use Illuminate\Contracts\View\View;
use SURF\Core\Controllers\TemplateController;
use SURF\Core\PostTypes\BasePost;
use SURF\Core\PostTypes\PostCollection;
use SURF\PostTypes\Agenda;
use SURF\Taxonomies\AgendaCategory;

/**
 * Class SingleSURFAgendaController
 * @package SURF
 */
class SingleSURFAgendaController extends TemplateController
{

	/**
	 * @param Agenda $event
	 * @return View
	 */
	public function handle( Agenda $event ): View
	{
		$relatedEvents = $event->showRelatedItems() ? static::getRelatedEvents( $event ) : new PostCollection();

		return $this->view( 'agenda.single', compact( 'event', 'relatedEvents' ) );
	}

	/**
	 * Gets up to three related events: events that share a category with this event, filled up with
	 * other recent events when enabled in the settings. An event without a category gets the most recent
	 * other events. The current event is always excluded.
	 * @param BasePost $event
	 * @return PostCollection
	 */
	public static function getRelatedEvents( BasePost $event ): PostCollection
	{
		$limit   = 3;
		$exclude = [ $event->ID() ];

		// An event without a category shows the most recent other events, as it always did
		$taxonomy = AgendaCategory::getName();
		$terms    = get_the_terms( $event->ID(), $taxonomy );
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return Agenda::query( [
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'no_found_rows'  => true,
				'post__not_in'   => $exclude,
			] );
		}

		// Events that share at least one category with this event
		$related = Agenda::query( [
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'no_found_rows'  => true,
			'post__not_in'   => $exclude,
			'tax_query'      => [
				[
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => wp_list_pluck( $terms, 'term_id' ),
				],
			],
		] );

		if ( !Agenda::fillRelatedItems() ) {
			return $related;
		}

		$missing = $limit - $related->count();
		if ( $missing <= 0 ) {
			return $related;
		}

		// Fill up with other recent events, without the ones already shown
		foreach ( $related as $item ) {
			$exclude[] = $item->ID();
		}
		$recent = Agenda::query( [
			'post_status'    => 'publish',
			'posts_per_page' => $missing,
			'no_found_rows'  => true,
			'post__not_in'   => $exclude,
		] );

		return $related->concat( $recent )->values();
	}

}
