<?php

/**
 * BlockrendererV1.php.
 */

namespace HighGround\Bulldozer;

require_once 'helpers.php';

use Exception;
use StoutLogic\AcfBuilder\FieldsBuilder;

/**
 * Base class to register a new block.
 *
 * Use this class to register an extra ACF block by extending this class.
 * Add context by using the block_context() method.
 *
 * The class then composes the context, html classes, additional notifications that you want to show
 * in the backend and finally checks first the parent theme and then the child theme to look for the twig partial.
 * This way you can overwrite the twig partial in the child theme.
 */
abstract class AbstractBlockRenderer
{
	public const BLOCK_VERSION = null;

	/**
	 * Array of css variables to add to to the styles.
	 */
	public array $css_variables = [];

	/**
	 * Fields registered to the block using AcfBuilder.
	 */
	public FieldsBuilder $registered_fields;

	/**
	 * Tracks children blocks.
	 */
	public array $children = [];

	/**
	 * Going to hold the block context.
	 *
	 * @var array
	 */
	protected $context;

	/**
	 * The rendered block attributes. Only visible on the frontend.
	 *
	 * @var \WP_Block
	 */
	protected $wp_block;

	/**
	 * Block title.
	 */
	protected static string $title;

	/**
	 * Block attributes. Visible on both front- and backend.
	 *
	 * @var array
	 */
	protected $attributes;

	/**
	 * Block content.
	 *
	 * @var string
	 */
	protected $content;

	/**
	 * Whether the block is showed on the frontend or backend. Backend returns true.
	 */
	protected bool $is_preview;

	/**
	 * Current block id.
	 */
	protected string $block_id;

	/**
	 * Current post id where the block belongs to.
	 *
	 * @var int
	 */
	protected $post_id;

	/**
	 * Block name with acf/ prefix.
	 */
	protected string $name = '';

	/**
	 * Block slug without acf/prefix.
	 */
	protected string $slug;

	/**
	 * Field data retrieved by get_fields();.
	 *
	 * @var array
	 */
	protected $fields = [];

	/**
	 * Array of classes that are appended to the wrapper element.
	 */
	protected array $classes = [];

	/**
	 * Array of notifications.
	 * Notifications are added by compose_notification().
	 *
	 * @method compose_notification()
	 */
	protected static array $notifications = [];

	/*
	 * Boolean whether block is disabled or not.
	 *
	 * @var bool
	 */
	protected bool $block_disabled = false;

	protected bool $disabled_notification_added = false;

	/**
	 * Custom warning text shown instead of the default disabled message.
	 */
	protected string $disabled_message = '';

	/**
	 * Compiled css that gets injected.
	 */
	protected string $compiled_css = '';

	/**
	 * Passes the register method to acf.
	 */
	public function __construct()
	{
		add_action('acf/include_fields', [$this, 'register_block']);
	}

	/**
	 * Register fields to the block.
	 *
	 * The array is passed to the acf_register_block_type() function that registers the block with ACF.
	 *
	 * @see https://github.com/StoutLogic/acf-builder
	 *
	 * @return FieldsBuilder
	 */
	abstract public function add_fields(): object;

	/**
	 * Add extra block context.
	 *
	 * Use this function to pass the results of a query, add an asset or add modifier classes.
	 *
	 * @param array $context the context that is passed to the twig partial
	 */
	abstract public function block_context($context): array;

	/**
	 * Handles the block registration on init.
	 *
	 * Methods differ from v1 to v2.
	 */
	abstract public function register_block(): void;

	/**
	 * Add css variable with the value based on an acf field.
	 *
	 * @api
	 * @since 1.8.0
	 *
	 * @param string       $field_name   acf field name
	 * @param string       $css_var_name the css variable without the -- prefix
	 * @param false|string $selector     the css selector where the css variable should be applied
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 *  $this->add_css_var('color_card_bg', 'card-base-background-color', '.crd');
	 *
	 *  return $context;
	 * }
	 * ```
	 */
	public function add_css_var(string $field_name, string $css_var_name, false|string $selector = false)
	{
		if (!empty($this->fields[$field_name])) {
			$this->css_variables[] = [
				'variable' => '--' . $css_var_name,
				'value' => $this->fields[$field_name],
				'selector' => $selector,
			];
		}
	}

	/**
	 * Compose a notification to be shown in the backend.
	 *
	 * @api
	 * @param string $message the message, translatable
	 * @param string $type    type of notification, can be notice, warning or error
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 * $posts = Timber::get_posts([
	 *    'post_type' => 'post',
	 *    'posts_per_page' => 3,
	 * ])->to_array();
	 * if (empty($posts)) {
	 *   $this->add_notification(__('Please add some posts.', 'wp-lemon-child'), 'warning');
	 * }
	 * ```
	 */
	public static function add_notification(string $message, string $type)
	{
		$types = [
			'success' => false,
			'notice' => false,
			'warning' => __('Warning', 'bulldozer'),
			'error' => __('Error', 'bulldozer'),
		];

		array_push(
			self::$notifications,
			[
				'title' => sprintf(__('%s block', 'bulldozer'), self::$title),
				'message' => wp_kses(
					$message,
					[
						'code' => [],
						'br'   => [],
						'a'	 => [
							'href'   => [],
							'target' => [],
						],
					]
				),
				'type' => $type,
				'type_name' => $types[$type],
			]
		);
	}

	/**
	 * Generate inner blocks appender.
	 *
	 * @api
	 * @param array|false  $allowed_blocks array with allowed blocks or false
	 * @param array|false  $template       array with template
	 * @param false|string $classes        string with classes
	 * @param false|string $orientation    string with orientation, can be 'horizontal' or 'vertical'
	 * @param bool|string  $templatelock   true or one of 'all' or 'insert'. True defaults to 'all'.
	 *
	 * @return string $inner_blocks the inner blocks appender
	 *
	 * @since 3.3.0
	 *
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 *  $args = [
	 *      'InnerBlocks' => self::create_inner_blocks($allowed_blocks, $template, 'row archive-content', 'horizontal'),
	 *  ];
	 *  return array_merge($context, $args);
	 * }
	 * ```
	 */
	public static function create_inner_blocks(array|false $allowed_blocks = false, array|false $template = false, false|string $classes = false, false|string $orientation = false, bool|string $templatelock = false): string
	{
		if ($allowed_blocks) {
			$allowed_blocks = esc_attr(wp_json_encode($allowed_blocks));
		}

		if ($template) {
			$template = esc_attr(wp_json_encode($template));
		}

		if ($classes) {
			$classes = esc_attr($classes);
		}

		if ($orientation) {
			$orientation = esc_attr($orientation);
		}

		if ($templatelock && true === $templatelock) {
			$templatelock = esc_attr('all');
		} elseif ($templatelock) {
			$templatelock = esc_attr($templatelock);
		}

		$inner_blocks = '<InnerBlocks';
		$inner_blocks .= $allowed_blocks ? ' allowedBlocks="' . $allowed_blocks . '"' : '';
		$inner_blocks .= $template ? ' template="' . $template . '"' : '';
		$inner_blocks .= $classes ? ' class="' . $classes . '"' : '';
		$inner_blocks .= $orientation ? ' orientation="' . $orientation . '"' : '';
		$inner_blocks .= $templatelock ? ' templateLock="' . $templatelock . '"' : '';

		// if ($block_render_appender) {
		// 	$inner_blocks .= ' renderAppender="ButtonBlockAppender"';
		// }

		$inner_blocks .= ' />';

		return $inner_blocks;
	}

	/**
	 * Setup a new field group using AcfBuilder.
	 *
	 * We create the group & set the location.
	 *
	 * @param string $name the block name
	 * @param string $slug the block slug
	 *
	 * @return FieldsBuilder
	 */
	protected function setup_fields_group($name, $slug)
	{
		$this->registered_fields = new FieldsBuilder(
			$slug,
			[
				'title' => sprintf(__('Block - %s', 'bulldozer'), ucfirst($slug)),
			]
		);

		$this->registered_fields
			->setLocation('block', '==', $name);

		return $this->registered_fields;
	}


	/**
	 * A way to deprecate a block.
	 *
	 * @example Use this field in your block.json file to deprecate a block:
	 * ```json
	 * ...
	 * "supports": {
	 *    "mode": false,
	 *    "align": false,
	 *    "deprecated": {
	 *        "use": "acf/text-and-image",
	 *        "since": "23-05-2025"
	 *    }
	 * }
	 * ```
	 *
	 * @return void
	 */
	protected function maybe_add_deprecation_notice()
	{
		if (!isset($this->attributes['supports']['deprecated'])) {
			return false;
		}

		$deprecation = $this->attributes['supports']['deprecated'];
		$message = sprintf(__('This block is deprecated since %1$s. Please replace this block in favor of %2$s.', 'bulldozer'), $deprecation['since'], $deprecation['use']);
		$this->add_notification($message, 'warning');

		return true;
	}

	/**
	 * Method to retrieve the block wrapper attributes.
	 *
	 * This method is a copy of the get_block_wrapper_attributes() method from WordPress with the exception
	 * that we filter out some specific classes
	 *
	 * @since 4.2.0
	 * @see https://developer.wordpress.org/reference/functions/get_block_wrapper_attributes/
	 *
	 * @param array    $classes          array of classes to add to the block
	 * @param string[] $extra_attributes array of extra attributes to render on the block wrapper
	 *
	 * @return string string of HTML attributes
	 */
	protected function get_block_wrapper_attributes(array $classes, array $extra_attributes = []): string
	{
		$new_attributes = \WP_Block_Supports::get_instance()->apply_block_supports();

		if (empty($new_attributes) && empty($extra_attributes)) {
			return '';
		}

		// This is hardcoded on purpose.
		// We only support a fixed list of attributes.
		$attributes = [
			'class' => implode(' ', $classes),
		];
		$attributes_to_merge = ['style', 'id'];

		foreach ($attributes_to_merge as $attribute_name) {
			if (empty($new_attributes[$attribute_name]) && empty($extra_attributes[$attribute_name])) {
				continue;
			}

			if (empty($new_attributes[$attribute_name])) {
				$attributes[$attribute_name] = $extra_attributes[$attribute_name];

				continue;
			}

			if (empty($extra_attributes[$attribute_name])) {
				$attributes[$attribute_name] = $new_attributes[$attribute_name];

				continue;
			}

			$attributes[$attribute_name] = $extra_attributes[$attribute_name] . ' ' . $new_attributes[$attribute_name];
		}

		foreach ($extra_attributes as $attribute_name => $value) {
			$attributes[$attribute_name] = $value;
		}

		$normalized_attributes = [];
		foreach ($attributes as $key => $value) {
			$normalized_attributes[] = $key . '="' . esc_attr($value) . '"';
		}

		return implode(' ', $normalized_attributes);
	}

	/**
	 * Disable the block when its disable field is set.
	 *
	 * Checks registered block supports for 'showDisableButton'.
	 * 
	 * @example
	 * 
	 * ```json
	 * ...
	 * "supports": {
	 *    "mode": false,
	 *    "align": false,
	 *    "showDisableButton": true
	 * }
	 * ```
	 * 
	 *
	 * @return bool
	 */
	protected function maybe_disable_block()
	{
		if (!isset($this->attributes['supports']['showDisableButton'])) {
			return false;
		}

		if (!isset($this->fields['is_disabled']) || false === $this->fields['is_disabled']) {
			return false;
		}

		$this->set_disabled();

		return true;
	}

	/**
	 * Add blockrenderer hidden fields.
	 *
	 * @param false|\WP_Block_Type $block the block object
	 */
	protected function add_hidden_fields($block)
	{
		if (isset($block->supports['showDisableButton'])) {
			$this->registered_fields
				->addTrueFalse(
					'is_disabled',
					[
						'label' => __('Disable block', 'bulldozer'),
						'instructions' => __('You can disable the block if you need to temporarily hide its content. For example, an announcement block can be still kept inside the editor but will not be show until it\'s enabled again.', 'bulldozer'),
						'ui' => 1,
						'ui_on_text' => __('True', 'bulldozer'),
						'ui_off_text' => __('False', 'bulldozer'),
					]
				);
		}
	}

	/**
	 * Add style block to the block when css variables are set.
	 */
	protected function generate_css_variables()
	{
		if (empty($this->css_variables)) {
			return;
		}

		$base_selector = '#' . $this->attributes['id'];
		// loop through the css variables and group them by selector
		$grouped_css_variables = [
			'default' => [],
		];

		foreach ($this->css_variables as $item) {
			if (empty($item['selector'])) {
				$grouped_css_variables['default'][] = $item;
			} else {
				$grouped_css_variables[$item['selector']][] = $item;
			}
		}

		$compiled_css = '';

		foreach ($grouped_css_variables as $selector => $css_variables) {
			if (empty($css_variables)) {
				continue;
			}

			$compiled_selector = 'default' === $selector ? $base_selector : $base_selector . ' ' . $selector;
			$compiled_css .= $compiled_selector . '{';
			foreach ($css_variables as $item) {
				$compiled_css .= $item['variable'] . ':' . $item['value'] . ';';
			}
			$compiled_css .= '}';
		}
		unset($grouped_css_variables);
		$this->css_variables = [];
		$this->compiled_css .= $compiled_css;
	}

	/**
	 * Build the block html classes.
	 */
	protected function add_block_classes()
	{
		$attributes = $this->attributes;
		$fields = $this->fields;
		$this->classes[] = $this->slug;

		$this->classes = array_unique($this->classes);

		if (isset($attributes['className']) && !empty($attributes['className'])) {
			$classes = esc_attr($attributes['className']);
			$classes = explode(' ', $attributes['className']);
			$this->classes = array_merge($this->classes, $classes);
		}

		if (isset($attributes['align']) && !empty($attributes['align'])) {
			$this->classes[] = 'align' . esc_attr($attributes['align']);
		}

		if (isset($attributes['backgroundColor']) && !empty($attributes['backgroundColor'])) {
			$this->classes[] = 'has-background';
			$this->classes[] = 'has-' . esc_attr($attributes['backgroundColor']) . '-background-color';
		}

		if (isset($attributes['textColor']) && !empty($attributes['textColor'])) {
			$this->classes[] = 'has-text-color';
			$this->classes[] = 'has-' . esc_attr($attributes['textColor']) . '-color';
		}

		if (isset($attributes['supports']['align_content']) && 'matrix' == $attributes['supports']['align_content'] && !empty($attributes['align_content'])) {
			$alignment = str_replace(' ', '-', esc_attr($attributes['align_content']));
			$this->classes[] = 'has-custom-content-position';
			$this->classes[] = 'is-position-' . $alignment;
		}

		if (isset($attributes['supports']['align_content']) && true === $attributes['supports']['align_content'] && !empty($attributes['align_content'])) {
			$alignment = str_replace(' ', '-', esc_attr($attributes['align_content']));
			$this->classes[] = 'is-vertically-aligned-' . $alignment;
		}

		if (isset($attributes['gradient']) && !empty($attributes['gradient'])) {
			$this->classes[] = 'has-background-gradient';
			$this->classes[] = 'has-' . esc_attr($attributes['gradient']) . '-gradient-background';
		}

		if (isset($attributes['supports']['alignContent']) && 'matrix' == $attributes['supports']['alignContent'] && !empty($attributes['alignContent']) && 'top left' !== $attributes['alignContent']) {
			$alignment = str_replace(' ', '-', esc_attr($attributes['alignContent']));
			$this->classes[] = 'has-custom-content-position';
			$this->classes[] = 'is-position-' . $alignment;
		}

		if (isset($attributes['supports']['alignContent']) && true === $attributes['supports']['alignContent'] && !empty($attributes['alignContent'])) {
			$alignment = str_replace(' ', '-', esc_attr($attributes['alignContent']));
			$this->classes[] = 'is-vertically-aligned-' . $alignment;
		}

		if (isset($attributes['align_text']) && !empty($attributes['align_text'] && 'left' !== $attributes['align_text'])) {
			$this->classes[] = 'has-text-align-' . esc_attr($attributes['align_text']);
		}

		if (isset($fields['image_dim']) && !empty($fields['image_dim'])) {
			$this->classes[] = 'has-background-dim';
			$this->classes[] = 'has-background-dim-' . esc_attr($fields['image_dim']);
		}

		/*
		 * This is a hack to make sure that the block supports are applied.
		 *
		 * @link https://github.com/woocommerce/woocommerce-blocks-hydration-experiments/blob/acf16e70a89a7baf968ef26d7c4d8a0479a62db5/src/BlockTypesController.php#L186
		 */
		\WP_Block_Supports::$block_to_render['blockName'] = $attributes['name'];
		$attributes = \WP_Block_Supports::get_instance()->apply_block_supports();

		if (isset($attributes['className'])) {
			$current_classes = explode(' ', $attributes['class']);
			$this->classes = array_merge($this->classes, $current_classes);
		}

		$this->classes = array_filter(
			$this->classes,
			function ($class) {
				return !preg_match('/^wp-block-acf/', $class);
			}
		);

		foreach ($this->classes as $class) {
			if (strpos($class, ' ') !== false) {
				$classes = explode(' ', $class);
				$this->classes = array_merge($this->classes, $classes);
			}
		}

		// add $this->slug  as class at the start
		array_unshift($this->classes, $this->slug);

		/**
		 * Filters the block classes before rendering.
		 *
		 * `$slug` The block slug.
		 *
		 * @since 5.10.0
		 * @param array<string> $classes Array of block classes.
		 * @param array        $fields  Array of block fields values.
		 * @param array        $attributes Array of block attributes.
		 * @return array<string>
		 * @example
		 * ```php
		 * add_filter('bulldozer/blockrenderer/block/section/classes', function (array $classes, array $fields, array $attributes) {
		 *     // Add a custom class based on a field value
		 *    if (!empty($fields['custom_field'])) {
		 *        $classes[] = 'custom-class-' . $fields['custom_field'];
		 *    }
		 *
		 *    return $classes;
		 * }, 10, 3);
		 * ```
		 */
		$this->classes = apply_filters('bulldozer/blockrenderer/block/' . $this->slug . '/classes', $this->classes, $this->fields, $this->attributes);

		$this->classes = array_unique($this->classes);
	}

	/**
	 * Generate the css for the block.
	 *
	 * @return string
	 */
	protected function generate_css()
	{
		if (!$this->compiled_css) {
			return;
		}

		return '<style>' . $this->compiled_css . '</style>';
	}

	/**
	 * Add class to block classes.
	 *
	 * When an array is passed, it will merge the array with the existing classes.
	 *
	 * @api
	 * @since 5.2.0
	 * @param string|array $class the class or array of classes
	 * @return void
	 *
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 * $this->add_class(['section', 'has-background']);
	 * return $context;
	 * }
	 * ```
	 */
	public function add_class(string|array $class)
	{
		if (is_array($class)) {
			$this->classes = array_merge($this->classes, $class);
			return;
		}
		array_push($this->classes, $class);
	}


	/**
	 * Add modifier class to block classes.
	 *
	 * @api
	 * @param string $modifier the part after the -- from the BEM principle
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 * if ($this->get_field('is_featured')) {
	 *  	$this->add_modifier_class('featured');
	 * }
	 * return $context;
	 * }
	 * ```
	 */
	public function add_modifier_class(string $modifier)
	{
		$this->add_class($this->slug . '--' . $modifier);
	}

	/**
	 * get ACF field value.
	 *
	 * @api
	 * @since 5.2.0
	 * @param string $field_name the field name
	 * @return mixed $field the field value
	 *
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 * 	$is_featured = $this->get_field('is_featured');
	 * 	return $context;
	 * }
	 * ```
	 */
	public function get_field(string $field_name)
	{
		return $this->fields[$field_name] ?? null;
	}

	/**
	 * Get block attribute.
	 *
	 * @since 5.5.1
	 * @api
	 * @param string $attribute_name the attribute name
	 * @return mixed the attribute value
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 * 	$align = $this->get_attribute('align');
	 * 	return $context;
	 * }
	 * ```
	 */
	public function get_attribute(string $attribute_name)
	{
		return $this->attributes[$attribute_name] ?? null;
	}

	/**
	 * Check if the block is rendered in preview mode.
	 *
	 * This is true when the block is rendered in the backend.
	 *
	 * Use this method to conditionally load assets or change the rendering.
	 *
	 * @since 5.5.1
	 * @api
	 * @return bool
	 *
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 * 	if ($this->is_preview()) {
	 *  		$this->add_notification(__('This is a preview mode.', 'wp-lemon-child'), 'notice');
	 * 	}
	 * 	return $context;
	 * }
	 * ```
	 */
	public function is_preview(): bool
	{
		return $this->is_preview;
	}

	/**
	 * Check if a warning or error notification was already added.
	 *
	 * @return bool
	 */
	protected function has_warning_or_error(): bool
	{
		foreach (self::$notifications as $notification) {
			if (in_array($notification['type'], ['warning', 'error'], true)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if the block is disabled for frontend rendering.
	 *
	 * Disabled blocks remain visible in editor previews. Adds the disabled
	 * warning once per render, including when set_disabled() is used, unless
	 * a warning or error notification was already added.
	 *
	 * @api
	 * @return bool
	 */
	public function is_disabled(): bool
	{
		if ($this->block_disabled && !$this->disabled_notification_added && !$this->has_warning_or_error()) {
			$message = '' !== $this->disabled_message
				? $this->disabled_message
				: __('This block is disabled and thus not visible on the frontend.', 'bulldozer');
			$this->add_notification($message, 'warning');
			$this->disabled_notification_added = true;
		}

		return $this->block_disabled && !$this->is_preview();
	}





	/**
	 * Get the block id.
	 *
	 * @since 5.5.1
	 * @api
	 * @return string
	 *
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 *   $block_id = $this->get_block_id();
	 *   return $context;
	 * }
	 * ```
	 */
	public function get_block_id(): string
	{
		return $this->attributes['id'] ?? '';
	}

	/**
	 * Get the block alignment.
	 *
	 * @since 5.9.1
	 * @api
	 * @return string
	 *
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 *   $post_id = $this->get_post_id();
	 *   return $context;
	 * }
	 * ```
	 */
	public function get_post_id(): int
	{
		return $this->post_id ?? 0;
	}

	/**
	 * Get the block alignment.
	 *
	 * @since 5.5.1
	 * @api
	 * @return string
	 *
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 *   $alignment = $this->get_block_alignment();
	 *   return $context;
	 *  }
	 * ```
	 */
	public function get_block_alignment(): string
	{
		return $this->attributes['align'] ?? '';
	}

	/**
	 * Check if the block is full width.
	 *
	 * @since 5.5.1
	 * @api
	 * @return bool
	 *
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 *  if ($this->is_full_width()) {
	 *      $this->add_class('has-background');
	 *  }
	 *  return $context;
	 * }
	 * ```
	 */
	public function is_full_width(): bool
	{
		return 'full' === $this->get_block_alignment();
	}

	/**
	 * Check if the block is wide width.
	 *
	 * @since 5.5.1
	 * @api
	 * @return bool
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 *  if ($this->is_wide_width()) {
	 *      $this->add_class('has-background');
	 *  }
	 *  return $context;
	 * }
	 * ```
	 */
	public function is_wide_width(): bool
	{
		return 'wide' === $this->get_block_alignment();
	}


	/**
	 * Mark the renderer's block as disabled.
	 *
	 * Sets the internal flag indicating the block is disabled so that subsequent
	 * rendering logic can treat this block as inactive or skip its output.
	 * An optional message replaces the default warning added by is_disabled().
	 *
	 * @since 5.5.1
	 * @api
	 * @param string $message optional custom warning text, translatable
	 * @return void
	 *
	 * @example
	 * ```php
	 * public function block_context($context): array
	 *  if (empty($this->get_field('gallery'))) {
	 *      $this->add_notification(__('Add images to the slider', 'wp-lemon-child'), 'warning');
	 *      $this->set_disabled(__('Add images to the slider', 'wp-lemon-child'));
	 *      return $context;
	 *  }
	 *  return $context;
	 * }
	 * ```
	 */
	public function set_disabled(string $message = '')
	{
		$this->block_disabled = true;
		$this->disabled_message = $message;
	}

	/**
	 * Add css to the compiled css.
	 *
	 * @since 5.5.1
	 * @api
	 * @param string $css the css to add
	 * @return string the compiled css
	 */
	public function add_css(string $css): string
	{
		$this->compiled_css .= $css;
		return $this->compiled_css;
	}

	/**
	 * Set the block alignment.
	 *
	 * @since 5.5.1
	 * @api
	 * @param string $alignment the alignment, can be wide or full
	 * @return void
	 *
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 * 	$this->set_alignment('full');
	 * 	return $context;
	 * }
	 * ```
	 */
	public function set_alignment(string $alignment): void
	{
		// can be wide or full
		if (!in_array($alignment, ['wide', 'full'])) {
			_doing_it_wrong('set_alignment', 'Alignment must be either "wide" or "full".', '5.8.1');
			return;
		}

		$this->attributes['align'] = $alignment;
	}

	/**
	 * Set a block attribute.
	 *
	 * @since 5.5.1
	 * @api
	 * @param string $attribute_name the attribute name
	 * @param mixed  $value          the value to set
	 * @return void
	 *
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 * 	$this->set_attribute('align', 'full');
	 * 	return $context;
	 * }
	 * ```
	 */
	public function set_attribute(string $attribute_name, mixed $value): void
	{
		$this->attributes[$attribute_name] = $value;
	}

	/**
	 * Set the block anchor.
	 *
	 * @since 5.5.1
	 * @api
	 * @param string $value the anchor value
	 * @return void
	 *
	 * @example
	 * ```php
	 * public function block_context($context): array
	 * {
	 * 	$this->set_anchor('my-custom-anchor');
	 * 	return $context;
	 * }
	 * ```
	 */
	public function set_anchor(string $value): void
	{
		$this->attributes['anchor'] = $value;
	}
}
