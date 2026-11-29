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

	public function guide(): string {
		return <<<'MD'
# Gutenberg through Synenia

- Content is block markup (<!-- wp:paragraph --><p>…</p><!-- /wp:paragraph -->). Read it with
  synenia/get-content before changing it, and keep the blocks valid.
- To write group, columns, column, paragraph, heading, buttons, button, list, list-item, image and
  custom HTML blocks, send blocks instead of content in create-draft and update-content: Synenia
  writes the markup the editor would save. Example: {"name": "core/heading", "attrs": {"level": 1,
  "content": "Hi", "textColor": "base"}}. blocks replace the whole content; for any other block use
  content.
- To change one piece of a page, do not send the whole page again: synenia/get-content lists the
  blocks in outline (path like "2.0.1", anchor, first words); then update-content with
  blocks_at {block: "2.0.1" or "#anchor", action: replace|before|after|append|remove} and the new
  blocks. The rest of the page stays exactly as it is.
- So that the user can change the look in the editor, give colors, gradients, spacing, fonts and
  borders as block attributes, not as classes of the theme: presets of the theme (backgroundColor,
  textColor, gradient, fontSize, fontFamily, borderColor: slugs from the theme.json) or style
  {color: {text, background, gradient}, spacing: {padding: {top…}, margin: {…}, blockGap},
  typography: {fontSize, fontWeight, lineHeight, letterSpacing, textTransform, fontStyle}, border:
  {color, style, width, radius (or {topLeft, topRight, bottomLeft, bottomRight}), top/right/bottom/left:
  {color, style, width}}, dimensions: {minHeight}, shadow}, e.g. "var:preset|color|accent-1" or
  "#2B2780". Each block takes only what it supports in WordPress; a refusal says what it takes.
  Prefer core blocks to custom HTML: an HTML block is edited only as code.
- Before building a page, read synenia/get-global-styles: the palette, font families and sizes and
  the spacing sizes of the theme, and the default font of headings. Use those slugs; a heading
  that needs another font than the theme's default needs fontFamily.
- Do not repeat the same look on many blocks (cards, labels, boxes): make it a block style variation
  once with synenia/set-block-style (e.g. "card" for core/group), then give those blocks only
  "className": "is-style-card". get-global-styles lists the variations that exist in block_styles.
  The look of headings, links and buttons for the whole site goes in the global styles
  (update-global-styles with merge=true, styles.elements.h2…), not on every block.
- Pages must work on phones: give grids layout.minimumColumnWidth (they wrap below it), and large
  font sizes and spacing as fluid values ("clamp(36px, 6vw, 56px)") or theme presets, not fixed px.
  A group inside a group takes the whole row; to keep it as small as its content (an icon tile),
  give the parent layout {type: flex, orientation: vertical, justifyContent: left}. The result of
  blocks lists what would not adapt in blocks_advice. With Synenia Pro, the procedure build-page
  and synenia/check-page-layout check the page at the widths of a computer, a tablet and a phone.
- Published pages and posts are never changed directly: synenia/update-content writes a draft copy
  (draft_copy). Show the user the preview_link, then synenia/publish-draft with confirm=true once
  they approve. More changes before publishing go to the same copy.
- Synced patterns (wp_block) and navigation menus (wp_navigation) change on the live site at once:
  update-content needs confirm=true for them.
- Global styles, templates and site identity are visible on the whole site at once (confirm=true).
  update-global-styles replaces the whole user layer: read it, change it, send it all back.
- Templates and global styles exist only with a block theme; classic themes (Astra, Divi…) use the
  Customizer or the page builder instead.
- New drafts, the first draft copy, the first customization of a template and uploaded media are
  not in the change journal; everything else here can be undone.
- To remove a page or post, synenia/trash-content moves it to the trash (confirm=true after the
  user approved; undoable). The home page and the posts page are refused. A published one stops
  being online: tell the user and check the links that point to it.
- Elementor or other builder pages: their content is not block markup, do not rewrite it here.
MD;
	}
}
