<?php

namespace Nsallsliders\NsAllSliders\Controller;

use Nsallsliders\NsAllSliders\Domain\Repository\GalleryRepository;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;

/***************************************************************
 *
 *  Copyright notice
 *
 *  (c) 2016
 *
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

/**
 * OwlController
 */
class OwlController extends ActionController
{
    public function __construct(
        protected GalleryRepository $galleryRepository
    )
    {
    }

    /**
     * @return ResponseInterface
     */
    public function listAction(): ResponseInterface
    {
        $pageRenderer = GeneralUtility::makeInstance(PageRenderer::class);
        $currentContentObject = $this->request->getAttribute('currentContentObject');
        $getContentId = (int)($currentContentObject->data['uid'] ?? 0);
        $settings = $this->settings;
        $extkey = $this->request->getControllerExtensionKey();

        $owlCarouselPath = 'EXT:ns_all_sliders/Resources/Public/slider/owl.carousel/';

        $normalizedParams = $this->request->getAttribute('normalizedParams');
        $isHttps = $normalizedParams instanceof NormalizedParams
            ? $normalizedParams->isHttps()
            : ($this->request->getUri()->getScheme() === 'https');
        $checkURL = $isHttps ? 'https://' : 'http://';
        $cssFiles = [
            'CSS1' => $checkURL . 'fonts.googleapis.com/css?family=Open+Sans:400italic,400,300,600,700',
            'CSS3' => 'assets/css/custom.css',
            'CSS4' => 'owl-carousel/owl.carousel.css',
            'CSS5' => 'owl-carousel/owl.theme.default.css',
            'CSS6' => 'owl-carousel/owl.transitions.css',
            'CSS7' => 'assets/js/google-code-prettify/prettify.css',
            'CSS9' => 'assets/css/animate.css'
        ];

        foreach ($cssFiles as $index => $cssFile) {
            $pageRenderer->addCssFile(
                $index == 'CSS1' ? $cssFile : $owlCarouselPath.$cssFile,
                'stylesheet',
                '',
                '',
                false
            );
        }

        // set js value for slider
        $configurationManager = GeneralUtility::makeInstance(ConfigurationManagerInterface::class);
        $typoScriptSetup = $configurationManager->getConfiguration(ConfigurationManagerInterface::CONFIGURATION_TYPE_FULL_TYPOSCRIPT);
        $constant = $typoScriptSetup['plugin.']['tx_nsallsliders_owlcarousel.']['settings.'] ?? [];

        if (!empty($constant['jQuery'])) {
            $pageRenderer->addJsFooterFile(
                $owlCarouselPath.'assets/js/jquery.min.js',
                'text/javascript',
                false
            );
        }
        // add js at footer
        $pageRenderer->addJsFooterFile(
            $owlCarouselPath.'owl-carousel/owl.carousel.js',
            'text/javascript',
            false
        );

        $sliderJsPath = 'EXT:ns_all_sliders/Resources/Public/slider/';
        if (!empty($settings['lightbox'])) {
            $pageRenderer->addCssFile(
                $sliderJsPath.'Fancybox/jquery.fancybox.min.css',
                'stylesheet',
                '',
                '',
                false
            );

            $pageRenderer->addJsFooterFile(
                $sliderJsPath.'Fancybox/jquery.fancybox.min.js',
                'text/javascript',
                false
            );
        }

        $owlOptions = $this->buildOwlCarouselOptions($settings, $constant);
        if (!empty($settings['thumbs'])) {
            $pageRenderer->addJsFooterFile(
                $sliderJsPath.'owl.carousel/assets/js/owl.carousel2.thumbs.js',
                'text/javascript',
                false
            );
            $owlOptions['thumbs'] = true;
            $owlOptions['thumbImage'] = true;
        }

        $owlOptionsJson = json_encode(
            $owlOptions,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
        );

        $jsFileContent = '
            <script>
                (function($) {
                    $("#owl-demo-' . $getContentId . '").owlCarousel(' . $owlOptionsJson . ');
                })(jQuery);
                function makePages() {
                    $.each(this.owl.userItems, function(i) {
                        $(".owl-controls .owl-page").eq(i)
                            .css({
                                "background": "url(" + $(this).find("img").attr("src") + ")",
                                "background-size": "cover"
                            })
                    });
                }
            </script>
        ';

        if (!empty($settings['lightbox'])) {
            $jsFileContent .= '
                <script>
                    // fancybox
                    $().fancybox({
                      selector : ".owl-item:not(.cloned) a",
                      backFocus : false
                    });
                </script>';
        }

        $pageRenderer->addFooterData(
            $jsFileContent,
            $extkey
        );

        //set storage folder
        $pid = (int)($settings['storage_pid_images'] ?? 0);
        if ($pid > 0) {
            $querySettings = $this->galleryRepository->createQuery()->getQuerySettings();
            $querySettings->setStoragePageIds([$pid]);
            $this->galleryRepository->setDefaultQuerySettings($querySettings);
        }

        $sliderHeight = $this->sanitizePositiveInt($settings['height'] ?? null);
        $imageWidth = $this->sanitizePositiveInt($settings['imageWidth'] ?? null);

        // show all images
        $galleries = $this->galleryRepository->findAll();
        $this->view->assignMultiple([
            'galleries' => $galleries,
            'settings' => $settings,
            'getContentId' => $getContentId,
            'sliderHeight' => $sliderHeight,
            'imageWidth' => $imageWidth,
        ]);
        return $this->htmlResponse();
    }

    /**
     * Resolve FlexForm / TypoScript defaults into a typed options array for safe JSON output.
     * Fallback rules match the previous inline-script behaviour.
     *
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $constant
     * @return array<string, mixed>
     */
    protected function buildOwlCarouselOptions(array $settings, array $constant): array
    {
        $items = $constant['Conitems'] ?? 1;
        if (isset($settings['items']) && is_numeric($settings['items']) && (int)$settings['items'] >= 2) {
            $items = (int)$settings['items'];
        } elseif (is_numeric($items)) {
            $items = (int)$items;
        }

        return [
            'autoplay' => $this->resolveBooleanOption($settings, 'autoPlay', $constant, 'ConAutoPlay'),
            'nav' => $this->resolveBooleanOption($settings, 'navigation', $constant, 'Connavigation'),
            'items' => $items,
            'lazyLoad' => $this->resolveBooleanOption($settings, 'lazyLoad', $constant, 'ConlazyLoad'),
            'mouseDrag' => $this->resolveBooleanOption($settings, 'mouseDrag', $constant, 'ConmouseDrag'),
            'touchDrag' => $this->resolveBooleanOption($settings, 'touchDrag', $constant, 'ContouchDrag'),
            'margin' => $this->resolveNumericOption($settings, 'margin', $constant, 'Conmargin'),
            'loop' => $this->resolveBooleanOption($settings, 'loop', $constant, 'Conloop'),
            'pullDrag' => $this->resolveBooleanOption($settings, 'pullDrag', $constant, 'ConpullDrag'),
            'freeDrag' => $this->resolveBooleanOption($settings, 'freeDrag', $constant, 'ConfreeDrag'),
            'stagePadding' => $this->resolveNumericOption($settings, 'stagePadding', $constant, 'ConstagePadding'),
            'merge' => $this->resolveBooleanOption($settings, 'merge', $constant, 'Conmerge'),
            // Previous code fell back to Conmerge (not ConmergeFit) when FlexForm was empty.
            'mergeFit' => $this->resolveBooleanOption($settings, 'mergeFit', $constant, 'Conmerge'),
            'autoWidth' => $this->resolveBooleanOption($settings, 'autoWidth', $constant, 'ConautoWidth'),
            'startPosition' => $this->resolveNumericOption($settings, 'startPosition', $constant, 'ConstartPosition'),
            'URLhashListener' => $this->resolveBooleanOption($settings, 'URLhashListener', $constant, 'ConURLhashListener'),
            'rewind' => $this->resolveBooleanOption($settings, 'rewind', $constant, 'Conrewind'),
            'navElement' => $this->resolveStringOption($settings, 'navElement', $constant, 'ConnavElement'),
            'slideBy' => $this->resolveSlideByOption($settings, $constant),
            'slideTransition' => $this->resolveStringOption($settings, 'slideTransition', $constant, 'ConslideTransition'),
            'dots' => $this->resolveBooleanOption($settings, 'dots', $constant, 'Condots'),
            'dotsEach' => $this->resolveBooleanOption($settings, 'dotsEach', $constant, 'CondotsEach'),
            'dotsData' => $this->resolveBooleanOption($settings, 'dotsData', $constant, 'CondotsData'),
            'lazyLoadEager' => $this->resolveNumericOption($settings, 'lazyLoadEager', $constant, 'ConlazyLoadEager'),
            'autoplayTimeout' => $this->resolveNumericOption($settings, 'autoplayTimeout', $constant, 'ConautoplayTimeout'),
            'autoplayHoverPause' => $this->resolveBooleanOption($settings, 'autoplayHoverPause', $constant, 'ConautoplayHoverPause'),
            'autoplaySpeed' => $this->resolveNumericOrBooleanOption($settings, 'autoplaySpeed', $constant, 'ConautoplaySpeed'),
            'navSpeed' => $this->resolveNumericOrBooleanOption($settings, 'navSpeed', $constant, 'ConnavSpeed'),
            // FlexForm may be numeric; empty FlexForm previously fell back to boolean emptiness of CondotsSpeed.
            'dotsSpeed' => $this->resolveDotsSpeedOption($settings, $constant),
            'dragEndSpeed' => $this->resolveBooleanOption($settings, 'dragEndSpeed', $constant, 'CondragEndSpeed'),
            'smartSpeed' => 450,
            'animateOut' => $this->resolveStringOption($settings, 'animateOut', $constant, 'ConanimateOut'),
            'animateIn' => $this->resolveStringOption($settings, 'animateIn', $constant, 'ConanimateIn'),
            'fallbackEasing' => $this->resolveStringOption($settings, 'fallbackEasing', $constant, 'ConfallbackEasing'),
            'info' => $this->resolveInfoOption($settings, $constant),
            'nestedItemSelector' => $this->resolveStringOption($settings, 'nestedItemSelector', $constant, 'ConnestedItemSelector'),
            'itemElement' => $this->resolveStringOption($settings, 'itemElement', $constant, 'ConitemElement'),
            'navContainer' => $this->resolveStringOption($settings, 'navContainer', $constant, 'ConnavContainer'),
            'dotsContainer' => $this->resolveStringOption($settings, 'dotsContainer', $constant, 'CondotsContainer'),
            'checkVisible' => $this->resolveCheckVisibleOption($settings, $constant),
        ];
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $constant
     */
    protected function resolveBooleanOption(array $settings, string $key, array $constant, string $constantKey): bool
    {
        if (isset($settings[$key]) && $settings[$key] !== '' && $settings[$key] !== null) {
            return $this->toBoolean($settings[$key]);
        }

        return ($constant[$constantKey] ?? '') !== '';
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $constant
     */
    protected function resolveNumericOption(array $settings, string $key, array $constant, string $constantKey): int|float
    {
        if (isset($settings[$key]) && $settings[$key] !== '' && is_numeric($settings[$key])) {
            return str_contains((string)$settings[$key], '.') ? (float)$settings[$key] : (int)$settings[$key];
        }

        $fallback = $constant[$constantKey] ?? 0;
        if (is_numeric($fallback)) {
            return str_contains((string)$fallback, '.') ? (float)$fallback : (int)$fallback;
        }

        return 0;
    }

    /**
     * Speed options historically accepted numeric FlexForm values and boolean TypoScript emptiness fallbacks.
     *
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $constant
     */
    protected function resolveNumericOrBooleanOption(array $settings, string $key, array $constant, string $constantKey): int|float|bool
    {
        if (isset($settings[$key]) && $settings[$key] !== '' && $settings[$key] !== null) {
            if (is_numeric($settings[$key])) {
                return str_contains((string)$settings[$key], '.') ? (float)$settings[$key] : (int)$settings[$key];
            }

            return $this->toBoolean($settings[$key]);
        }

        $fallback = $constant[$constantKey] ?? '';
        if ($fallback === '' || $fallback === null) {
            return false;
        }
        if (is_numeric($fallback)) {
            return str_contains((string)$fallback, '.') ? (float)$fallback : (int)$fallback;
        }

        return $this->toBoolean($fallback);
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $constant
     */
    protected function resolveStringOption(array $settings, string $key, array $constant, string $constantKey): string
    {
        if (isset($settings[$key]) && $settings[$key] !== '' && $settings[$key] !== null) {
            return (string)$settings[$key];
        }

        return (string)($constant[$constantKey] ?? '');
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $constant
     */
    protected function resolveSlideByOption(array $settings, array $constant): int|string
    {
        if (isset($settings['slideBy']) && $settings['slideBy'] !== '' && $settings['slideBy'] !== null) {
            if (is_numeric($settings['slideBy'])) {
                return (int)$settings['slideBy'];
            }

            return (string)$settings['slideBy'];
        }

        $fallback = $constant['ConslideBy'] ?? 1;
        if (is_numeric($fallback)) {
            return (int)$fallback;
        }

        return (string)$fallback;
    }

    /**
     * Preserves previous behaviour: FlexForm true/false, otherwise raw TypoScript ConcheckVisible (often "1").
     *
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $constant
     */
    protected function resolveCheckVisibleOption(array $settings, array $constant): bool|int
    {
        if (isset($settings['checkVisible']) && $settings['checkVisible'] !== '' && $settings['checkVisible'] !== null) {
            return $this->toBoolean($settings['checkVisible']);
        }

        $fallback = $constant['ConcheckVisible'] ?? '';
        if ($fallback === '' || $fallback === null) {
            return false;
        }
        if (is_numeric($fallback)) {
            return (int)$fallback;
        }

        return $this->toBoolean($fallback);
    }

    /**
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $constant
     */
    protected function resolveDotsSpeedOption(array $settings, array $constant): int|float|bool
    {
        if (isset($settings['dotsSpeed']) && $settings['dotsSpeed'] !== '' && $settings['dotsSpeed'] !== null) {
            if (is_numeric($settings['dotsSpeed'])) {
                return str_contains((string)$settings['dotsSpeed'], '.')
                    ? (float)$settings['dotsSpeed']
                    : (int)$settings['dotsSpeed'];
            }

            return $this->toBoolean($settings['dotsSpeed']);
        }

        return ($constant['CondotsSpeed'] ?? '') !== '';
    }

    /**
     * Owl `info` is a callback or false — only allow boolean-like FlexForm/TS values.
     *
     * @param array<string, mixed> $settings
     * @param array<string, mixed> $constant
     */
    protected function resolveInfoOption(array $settings, array $constant): bool
    {
        if (isset($settings['info']) && $settings['info'] !== '' && $settings['info'] !== null) {
            return $this->isExplicitBooleanValue($settings['info'])
                ? $this->toBoolean($settings['info'])
                : false;
        }

        return ($constant['Coninfo'] ?? '') !== '';
    }

    protected function isExplicitBooleanValue(mixed $value): bool
    {
        if (is_bool($value) || is_int($value) || is_float($value)) {
            return true;
        }

        $normalized = strtolower(trim((string)$value));

        return in_array($normalized, ['0', '1', 'true', 'false', 'yes', 'no', 'on', 'off'], true);
    }

    protected function toBoolean(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (int)$value !== 0;
        }

        $normalized = strtolower(trim((string)$value));

        return !in_array($normalized, ['', '0', 'false', 'no', 'off'], true);
    }

    protected function sanitizePositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        $intValue = (int)$value;

        return $intValue > 0 ? $intValue : null;
    }
}
