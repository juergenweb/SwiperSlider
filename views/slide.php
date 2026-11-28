<?php namespace ProcessWire;

/**
 * Default markup of a single slide.
 *
 * To customize, copy this file to /site/templates/SwiperSlider/slide.php.
 *
 * Variables available:
 * @var SwiperSliderRenderer $renderer
 * @var SwiperSlide $slide
 * @var int $index Zero based position
 * @var int $total Number of published slides
 * @var array $options All effective options
 */

$blocks = $slide->blocks; // number => safe HTML, only blocks with content
$buttons = $slide->buttons;
$overlay = (int) (round($slide->overlay / 10) * 10); // classes exist in 10% steps
$boxStyle = $slide->textBoxStyle(); // style of the single text block when it was positioned in the admin preview
$positionClass = $boxStyle !== '' ? 'swiper-slide__content--free' : 'swiper-slide__content--' . $slide->textPosition;
// Every element carries its own alignment class; a shared box is neutral (left)
$alignClass = 'swiper-slide__content--align-left';
$separate = $slide->layout() !== null; // every text block and the buttons are positioned separately

// Markup of the elements: text blocks (blk1 ...) and buttons
$parts = array();
foreach($blocks as $n => $html) {
	$blockIcon = $slide->blockIconHtml($n);
	$blockStyle = $slide->blockStyle($n, $options['bgPadding'], $options['bgRadius']) . $slide->timelineStyle(SwiperSlide::blockName($n)) . $slide->textFxStyle(SwiperSlide::blockName($n)) . ($slide->blockClass($n) !== '' ? '' : $slide->textShadowStyle(SwiperSlide::blockName($n)));
	$shapeKey = SwiperSlide::blockName($n);
	$parts[$shapeKey] = '<div class="swiper-slide__block' . ($slide->blockClass($n) !== '' ? ' ' . $renderer->esc($slide->blockClass($n)) : '') . $slide->alignClass($shapeKey) . $slide->hideClasses($shapeKey) . $slide->timelineClass($shapeKey) . $slide->shapeClass($shapeKey) . '"' . ($blockStyle !== '' ? ' style="' . $renderer->esc($blockStyle) . '"' : '') . '>' . $slide->shapeSvg($shapeKey, $slide->basename . '-' . $index . '-') . ($blockIcon['side'] ? $blockIcon['html'] . '<div class="swiper-slide__btext">' . $html . '</div>' : ($blockIcon['after'] ? '' : $blockIcon['html']) . $html . ($blockIcon['after'] ? $blockIcon['html'] : '')) . '</div>';
}
// Images (img1 ... img4): elements of their own
for($n = 1; $n <= SwiperSlide::MAX_IMAGES; $n++) {
	$imageHtml = $slide->imageHtml($n, (int) ($options['previewWidth'] ?? 0) ?: 1440, !empty($options['webp']));
	if($imageHtml === '') continue;
	$imgName = SwiperSlide::imageName($n);
	$imgStyle = $slide->imageStyle($n) . $slide->timelineStyle($imgName);
	$parts[$imgName] = '<div class="swiper-slide__image' . ($slide->imageClass($n) !== '' ? ' swiper-slide__image--own' : '') . $slide->alignClass($imgName) . $slide->hideClasses($imgName) . $slide->timelineClass($imgName) . '"' . ($imgStyle !== '' ? ' style="' . $renderer->esc($imgStyle) . '"' : '') . '>' . $imageHtml . '</div>';
}
// Icons (ico1 ... ico20): elements of their own, the icon fills the box
foreach($slide->icons() as $n => $iconData) {
	$icoName = SwiperSlide::iconName($n);
	$icoOwn = $iconData['class'] !== ''; // CSS classes of its own: no box styling, no rotation
	$icoStyle = ($icoOwn ? '' : $slide->boxStyle($icoName, 0, 0)) . $slide->timelineStyle($icoName);
	$parts[$icoName] = '<div class="swiper-slide__icon-el' . ($icoOwn ? ' swiper-slide__icon-el--own' : '') . $slide->alignClass($icoName) . $slide->hideClasses($icoName) . $slide->timelineClass($icoName) . '"' . ($icoStyle !== '' ? ' style="' . $renderer->esc($icoStyle) . '"' : '') . '>' . $slide->iconHtml($n, array($renderer, 'esc')) . '</div>';
}
$renderLink = function($button) use ($renderer, $options) {
	$label = $renderer->esc($button->label);
	// Own label for the mobile view: both are in the markup, the CSS shows one of them
	if($button->labelMobile !== '') $label = '<span class="swiper-slide__label swiper-slide__label--d">' . $label . '</span><span class="swiper-slide__label swiper-slide__label--m">' . $renderer->esc($button->labelMobile) . '</span>';
	if($button->iconSvg !== '') $label = $button->iconPos === 'after' ? $label . $button->iconSvg : $button->iconSvg . $label; // icon markup is safe, built from the bundled icon set
	return '<a class="' . $renderer->buttonClasses($button) . '"' . ($button->styleVars !== '' ? ' style="' . $renderer->esc($button->styleVars) . '"' : '') . ' href="' . $renderer->esc($button->href) . '"' .
		($button->target === '_blank' ? ' target="_blank"' : '') .
		($button->rel ? ' rel="' . $renderer->esc($button->rel) . '"' : '') . '>' . $label . '</a>';
};
$buttonElements = $slide->buttonElements();
if($separate) {
	// Every button is an element of its own (position, timeline, alignment ...)
	foreach($buttonElements as $name => $button) {
		$style = ($button->own ? '' : ($rowVars = SwiperSliderButton::rowVars($button->styleVars)) . $slide->defaultZoomStyle($name, $rowVars)) . $slide->fullHeightStyle($name) . $slide->timelineStyle($name);
		$parts[$name] = '<div class="swiper-slide__buttons' . $slide->alignClass($name) . $slide->fullClass($name) . ($button->own ? ' swiper-slide__buttons--own' : '') . $slide->hideClasses($name) . $slide->timelineClass($name) . '"' . ($style !== '' ? ' style="' . $renderer->esc($style) . '"' : '') . '>' . $renderLink($button) . '</div>';
	}
} elseif($buttonElements) {
	// One shared text box: the buttons stand side by side, with the settings of the first one
	$first = key($buttonElements);
	$links = '';
	foreach($buttonElements as $button) $links .= $renderLink($button);
	$style = ($buttonElements[$first]->own ? '' : SwiperSliderButton::rowVars($buttonElements[$first]->styleVars)) . $slide->fullHeightStyle($first) . $slide->timelineStyle($first);
	$parts['buttons'] = '<div class="swiper-slide__buttons' . ($buttonElements[$first]->own ? ' swiper-slide__buttons--own' : '') . $slide->alignClass($first) . $slide->hideClasses($first) . $slide->timelineClass($first) . '"' . ($style !== '' ? ' style="' . $renderer->esc($style) . '"' : '') . '>' . $links . '</div>';
}
?>
<?php $slideVars = $slide->buttonSizeStyle() . $slide->buttonTextStyle() . $slide->buttonHoverStyle(); ?>
<div class="swiper-slide"<?= $slideVars !== '' ? ' style="' . $renderer->esc($slideVars) . '"' : '' ?>>
	<?= $renderer->picture($slide, $index) ?>
	<?php if($overlay > 0): ?>
		<span class="swiper-slide__overlay swiper-slide__overlay--<?= $overlay ?>" aria-hidden="true"></span>
	<?php endif; ?>
	<?php if($separate): ?>
		<?php $layers = $slide->zOrder() ? array_flip($slide->layerOrder(array_keys($parts))) : array(); // own layer order only when it was set in the admin ?>
		<?php foreach($parts as $name => $html): ?>
			<div class="swiper-slide__content swiper-slide__content--free swiper-slide__content--<?= $name ?> <?= $slide->contentAlignClass($name) ?>" style="<?= $renderer->esc($slide->elementStyle($name) . (isset($layers[$name]) ? 'z-index:' . ($layers[$name] + 1) . ';' : '')) ?>">
				<?= $html ?>
			</div>
		<?php endforeach; ?>
	<?php elseif(count($parts)): ?>
		<div class="swiper-slide__content <?= $positionClass ?> <?= $alignClass ?>"<?= $boxStyle !== '' ? ' style="' . $renderer->esc($boxStyle) . '"' : '' ?>>
			<?= implode("\n\t\t\t", $parts) ?>
		</div>
	<?php endif; ?>
</div>
