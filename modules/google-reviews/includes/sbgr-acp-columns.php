<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The review fields as Admin Columns Pro column types. Read in by
 * sbgr_acp_types() only once ACP 7 asks for its column types, as these extend
 * ACP's own classes.
 *
 * Each column says what it shows (a formatter), how it sorts, what Add Filter
 * offers (ACP's Smart Filtering comparisons) and what goes in an export.
 */

use AC\FormatterCollection;
use AC\MetaType;
use AC\Setting\Config;
use AC\Type\Value;
use ACP\Search\Comparison\Meta as SearchMeta;
use ACP\Sorting\Model\MetaFactory;
use ACP\Sorting\Type\DataType;

/** Every column type here, in the order ACP lists them. */
function sbgr_acp_column_classes() {
	return array(
		'sbgr_Acp_Rating',
		'sbgr_Acp_Date',
		'sbgr_Acp_Business',
		'sbgr_Acp_Source',
		'sbgr_Acp_Reply',
		'sbgr_Acp_Author_Reviews',
	);
}

/** Turns a review's ID into what a column shows, through a callback. */
class sbgr_Acp_Formatter implements AC\Formatter {

	private $callback;

	public function __construct( callable $callback ) {
		$this->callback = $callback;
	}

	public function format( Value $value ) {
		return $value->with_value( call_user_func( $this->callback, (int) $value->get_id() ) );
	}
}

/** What every column here shares: the group, a value from the review's ID, and sorting on one field. */
abstract class sbgr_Acp_Column extends ACP\Column\AdvancedColumnFactory {

	/** The post meta field the column sorts and filters on. */
	abstract protected function meta_key();

	/** What the column shows for one review. */
	abstract public function display( $post_id );

	/** What an export holds for one review. Plain text. */
	public function plain( $post_id ) {
		return wp_strip_all_tags( (string) $this->display( $post_id ) );
	}

	protected function get_group(): ?string {
		return 'sbgr';
	}

	protected function get_formatters( Config $config ): FormatterCollection {
		return parent::get_formatters( $config )->prepend( new sbgr_Acp_Formatter( array( $this, 'display' ) ) );
	}

	protected function get_export( Config $config ): ?FormatterCollection {
		return FormatterCollection::from_formatter( new sbgr_Acp_Formatter( array( $this, 'plain' ) ) );
	}

	protected function get_sorting( Config $config ): ?ACP\Sorting\Model\QueryBindings {
		return ( new MetaFactory() )->create( MetaType::create_post_meta(), $this->meta_key() );
	}

	protected function meta( $post_id ) {
		return get_post_meta( $post_id, $this->meta_key(), true );
	}

	protected function dash() {
		return '<span class="sbgr-muted">&ndash;</span>';
	}
}

/** Star rating: stars in the list, the number in exports, filter by 3 or more, 2 or less and so on. */
class sbgr_Acp_Rating extends sbgr_Acp_Column {

	public function get_column_type(): string {
		return 'sbgr-rating';
	}

	public function get_label(): string {
		return 'Star rating';
	}

	protected function meta_key() {
		return 'sbgr_rating';
	}

	public function display( $post_id ) {
		$rating = (int) $this->meta( $post_id );

		if ( $rating < 1 || $rating > 5 ) {
			return $this->dash();
		}

		return '<span class="sbgr-stars" title="' . esc_attr( $rating . ' out of 5' ) . '">' . str_repeat( '&#9733;', $rating ) . '<span class="sbgr-stars-off">' . str_repeat( '&#9733;', 5 - $rating ) . '</span></span>';
	}

	public function plain( $post_id ) {
		$rating = (int) $this->meta( $post_id );

		return $rating ? (string) $rating : '';
	}

	protected function get_sorting( Config $config ): ?ACP\Sorting\Model\QueryBindings {
		return ( new MetaFactory() )->create( MetaType::create_post_meta(), $this->meta_key(), DataType::create_numeric() );
	}

	protected function get_search( Config $config ): ?ACP\Search\Comparison {
		return new SearchMeta\Number( $this->meta_key() );
	}
}

/** The date the review was left on Google: before, after, between, last 30 days and so on. */
class sbgr_Acp_Date extends sbgr_Acp_Column {

	public function get_column_type(): string {
		return 'sbgr-date';
	}

	public function get_label(): string {
		return 'Review date';
	}

	protected function meta_key() {
		return 'sbgr_timestamp';
	}

	public function display( $post_id ) {
		$ts = (int) $this->meta( $post_id );

		return $ts ? esc_html( wp_date( 'j M Y', $ts ) ) : $this->dash();
	}

	public function plain( $post_id ) {
		$ts = (int) $this->meta( $post_id );

		return $ts ? wp_date( 'Y-m-d', $ts ) : '';
	}

	protected function get_sorting( Config $config ): ?ACP\Sorting\Model\QueryBindings {
		return ( new MetaFactory() )->create( MetaType::create_post_meta(), $this->meta_key(), DataType::create_numeric() );
	}

	protected function get_search( Config $config ): ?ACP\Search\Comparison {
		return SearchMeta\DateFactory::create(
			SearchMeta\DateFactory::FORMAT_UNIX_TIMESTAMP,
			$this->meta_key(),
			( new AC\Meta\QueryMetaFactory() )->create_with_post_type( $this->meta_key(), sbgr_Module::CPT )
		);
	}
}

/** Which connected business the review belongs to: filter by business. */
class sbgr_Acp_Business extends sbgr_Acp_Column {

	public function get_column_type(): string {
		return 'sbgr-business';
	}

	public function get_label(): string {
		return 'Business';
	}

	protected function meta_key() {
		return 'sbgr_place_id';
	}

	public function display( $post_id ) {
		$pid = (string) $this->meta( $post_id );

		return '' !== $pid ? esc_html( sbgr_business_name( $pid ) ) : $this->dash();
	}

	protected function get_search( Config $config ): ?ACP\Search\Comparison {
		$choices = array();

		foreach ( sbgr_businesses() as $b ) {
			$choices[ $b['place_id'] ] = $b['business_name'] ? $b['business_name'] : $b['place_id'];
		}

		return new SearchMeta\Select( $this->meta_key(), $choices );
	}
}

/** Pulled from Google or added by hand. */
class sbgr_Acp_Source extends sbgr_Acp_Column {

	public function get_column_type(): string {
		return 'sbgr-source';
	}

	public function get_label(): string {
		return 'Source';
	}

	protected function meta_key() {
		return 'sbgr_source';
	}

	public function display( $post_id ) {
		return 'outscraper' === $this->meta( $post_id ) ? 'Google' : 'Manual';
	}

	protected function get_search( Config $config ): ?ACP\Search\Comparison {
		return new SearchMeta\Select(
			$this->meta_key(),
			array(
				'outscraper' => 'Google',
				'manual'     => 'Manual',
			)
		);
	}
}

/** The business's reply: filter by replied or not. */
class sbgr_Acp_Reply extends sbgr_Acp_Column {

	public function get_column_type(): string {
		return 'sbgr-reply';
	}

	public function get_label(): string {
		return 'Reply';
	}

	protected function meta_key() {
		return 'sbgr_owner_answer';
	}

	public function display( $post_id ) {
		$reply = trim( (string) $this->meta( $post_id ) );

		return '' !== $reply ? esc_html( wp_trim_words( $reply, 14 ) ) : $this->dash();
	}

	public function plain( $post_id ) {
		return trim( (string) $this->meta( $post_id ) );
	}

	protected function get_search( Config $config ): ?ACP\Search\Comparison {
		return new SearchMeta\EmptyNotEmpty( $this->meta_key() );
	}
}

/** How many reviews the reviewer has left on Google: spot first timers. */
class sbgr_Acp_Author_Reviews extends sbgr_Acp_Column {

	public function get_column_type(): string {
		return 'sbgr-author-reviews';
	}

	public function get_label(): string {
		return 'Reviewer\'s reviews';
	}

	protected function meta_key() {
		return 'sbgr_author_reviews';
	}

	public function display( $post_id ) {
		$n = $this->meta( $post_id );

		return '' !== $n ? esc_html( number_format_i18n( (int) $n ) ) : $this->dash();
	}

	protected function get_sorting( Config $config ): ?ACP\Sorting\Model\QueryBindings {
		return ( new MetaFactory() )->create( MetaType::create_post_meta(), $this->meta_key(), DataType::create_numeric() );
	}

	protected function get_search( Config $config ): ?ACP\Search\Comparison {
		return new SearchMeta\Number( $this->meta_key() );
	}
}
