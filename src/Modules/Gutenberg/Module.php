<?php

namespace Synenia\Modules\Gutenberg;

use Synenia\Modules\Base_Module;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Module extends Base_Module {

	protected $id          = 'gutenberg';
	protected $label       = 'Gutenberg';
	protected $description = 'Pages, posts, synced patterns and menus with the block editor; global styles, templates, media and site identity (block themes). Published content is changed through draft copies.';
	protected $abilities   = array(
		Abilities\List_Content::class,
		Abilities\Get_Content::class,
		Abilities\Create_Draft::class,
		Abilities\Update_Content::class,
		Abilities\Publish_Draft::class,
		Abilities\Trash_Content::class,
		Abilities\Get_Global_Styles::class,
		Abilities\Update_Global_Styles::class,
		Abilities\Set_Block_Style::class,
		Abilities\List_Templates::class,
		Abilities\Get_Template::class,
		Abilities\Update_Template::class,
		Abilities\Upload_Media::class,
		Abilities\Get_Site_Identity::class,
		Abilities\Update_Site_Identity::class,
	);

	/** The autosave of a user for a page: the change of the AI to a published page (#177). */
	public function target_types(): array {
		return array( new \Synenia\Journal\Targets\Autosave_Target() );
	}

	/** The block editor hears when the AI changes the page open there (#170). */
	public function boot(): void {
		Editor_Watch::init();
	}

	public function guide(): string {
		return <<<'MD'
# Gutenberg through Synenia

- Content is block markup (<!-- wp:paragraph --><p>…</p><!-- /wp:paragraph -->). Read it with
  synenia/get-content before changing it, and keep the blocks valid.
- To write group, columns, column, paragraph, heading, buttons, button, list, list-item, image,
  separator, spacer (height), details (summary, showContent, inner blocks: FAQ), shortcode (text: the
  shortcode only), navigation, icon, cover and custom HTML blocks, send blocks instead of content in
  create-draft and update-content: Synenia
  writes the markup the editor would save. Example: {"name": "core/heading", "attrs": {"level": 1,
  "content": "Hi", "textColor": "base"}}. blocks replace the whole content; for any other block use
  content.
- To change one piece of a page, do not send the whole page again: synenia/get-content lists the
  blocks in outline (path like "2.0.1", anchor, first words); then update-content with
  blocks_at {block: "2.0.1" or "#anchor", action: replace|before|after|append|remove} and the new
  blocks. To change only the layout of a block (e.g. minimumColumnWidth of a grid), action attrs
  with attrs {layout: {…}}, without the blocks. The rest of the page stays exactly as it is.
- So that the user can change the look in the editor, give colors, gradients, spacing, fonts and
  borders as block attributes, not as classes of the theme: presets of the theme (backgroundColor,
  textColor, gradient, fontSize, fontFamily, borderColor: slugs from the theme.json) or style
  {color: {text, background, gradient}, spacing: {padding: {top…}, margin: {…}, blockGap},
  typography: {fontSize, fontWeight, lineHeight, letterSpacing, textTransform, fontStyle}, border:
  {color, style, width, radius (or {topLeft, topRight, bottomLeft, bottomRight}), top/right/bottom/left:
  {color, style, width}}, dimensions: {minHeight} (a button: {width: "100%"}), shadow, elements:
  {link: {color: {text}}} for the colour of the links of a section}, e.g. "var:preset|color|accent-1"
  or "#2B2780". The alignment of the text is style.typography.textAlign (align is the width of the
  block: wide or full). Each block takes only what it supports in WordPress; a refusal says what it takes.
  Prefer core blocks to custom HTML: an HTML block is edited only as code.
- Navigation: core/navigation with ref (the id of an existing menu, wp_navigation) or with inner
  core/navigation-link {label, url} and core/navigation-submenu {label, url, inner links}, not both;
  overlayMenu never|mobile|always, layout {type: flex, justifyContent, orientation}. A menu by ref is
  shared: prefer it in headers.
- Separator: backgroundColor (preset) or style.color.background for its colour, gradient (preset)
  for a gradient; "className": "is-style-wide" or "is-style-dots" for the other two styles.
- Icons: core/icon {icon: "core/arrow-right"} takes an icon of the library of WordPress (the editor
  lists them), with textColor, style.dimensions.width, rotation 90|180|270, flipHorizontal. A drawing
  of your own: an SVG image from the media library (synenia/upload-media, only if the site accepts SVG)
  in an image block, or an HTML block with a clean SVG (no script, no on… attributes: refused).
- Content over an image (a hero, a label on a photo): core/cover {url and id of an image of the
  library, alt, dimRatio 0-100 for the overlay, overlayColor or customOverlayColor, minHeight and
  minHeightUnit, contentPosition "bottom left"…, isDark false for dark text} with the content as
  inner blocks. Small overlaps: a negative margin (style.spacing.margin.top "-2rem"). A bar that stays
  at the top while scrolling: a group with style.position {type: sticky, top: "0px"}, written only if
  the theme allows sticky (settings.position.sticky). No other positioning and no free CSS.
- To hide a block on a device: attrs.metadata {blockVisibility: {viewport: {mobile: false}}}
  (mobile: up to 480px, tablet: 480-782px, desktop: wider; the breakpoints of the theme if it sets
  settings.viewport), or {blockVisibility: false} everywhere. Not on HTML and shortcode blocks: put
  them in a group. Prefer a layout that adapts; hide a block only when a smaller one replaces it.
- Before building a page, read synenia/get-global-styles: the palette, font families and sizes and
  the spacing sizes of the theme, and the default font of headings. Use those slugs; a heading
  that needs another font than the theme's default needs fontFamily.
- Do not repeat the same look on many blocks (cards, labels, boxes): make it a block style variation
  once with synenia/set-block-style (e.g. "card" for core/group), then give those blocks only
  "className": "is-style-card". get-global-styles lists the variations that exist in block_styles.
  What the style groups cannot say goes in style.css of the variation: declarations of the block,
  then rules that start with & (the block), one level: "overflow: hidden; & img { border-radius: 12px; }".
  The look of headings, links and buttons for the whole site goes in the global styles
  (update-global-styles with merge=true, styles.elements.h2…), not on every block.
- Pages must work on phones: give grids layout.minimumColumnWidth (they wrap below it), and large
  font sizes and spacing as fluid values ("clamp(36px, 6vw, 56px)") or theme presets, not fixed px.
  Leads and subtitles from 20px up shrink too: a fontSize preset of the theme or "clamp(17px, 2.5vw, 20px)".
  A group inside a group takes the whole row; to keep it as small as its content (an icon tile),
  give the parent layout {type: flex, orientation: vertical, justifyContent: left}. The result of
  blocks lists what would not adapt in blocks_advice. With Synenia Pro, the procedure build-page
  and synenia/check-page-layout check the page at the widths of a computer, a tablet and a phone.
- Published pages and posts are never changed directly: synenia/update-content saves title, content
  and excerpt as the autosave of WordPress (autosave in the result), the version the editor offers
  with its own notice. Keep working on the id of the page: get-content, check-page-layout,
  render-page and preview-link show your change. Publish it with synenia/publish-draft (id of the
  page, confirm=true) once the user approves. If someone saves the page in the meantime, your change
  is behind: publish-draft refuses, read the page again and redo it. Template, categories, tags and
  featured image of a published page change live at once (confirm=true).
- To see a draft or your change to a published page without login (a browser of yours at the three
  widths, the user on a phone): synenia/preview-link gives a link for that page only, 30 minutes by
  default; tell the user until when it works.
- open_in_editor in get-content, update-content or publish-draft: someone has that page open in the
  block editor now. They see a notice to reload when you change it; if they save without reloading,
  your change is lost. Tell the user and ask before writing or publishing. When it is the same user
  Synenia is connected as, update-content refuses: the editor would write in the same autosave.
- Synced patterns (wp_block) and navigation menus (wp_navigation) change on the live site at once:
  update-content needs confirm=true for them.
- Global styles, templates and site identity are visible on the whole site at once (confirm=true).
  update-global-styles replaces the whole user layer: read it, change it, send it all back.
- Templates and global styles exist only with a block theme; classic themes (Astra, Divi…) use the
  Customizer or the page builder instead.
- New drafts, the first customization of a template and uploaded media are not in the change
  journal; everything else here can be undone, the autosave of a published page too.
- To remove a page or post, synenia/trash-content moves it to the trash (confirm=true after the
  user approved; undoable). The home page and the posts page are refused. A published one stops
  being online: tell the user and check the links that point to it.
- Elementor or other builder pages: their content is not block markup, do not rewrite it here.
MD;
	}
}
