<?php

/**
 * @file AcceptanceLetterPlugin.php
 *
 * Copyright (c) 2026
 * Distributed under the GNU GPL v3.
 *
 * @class AcceptanceLetterPlugin
 *
 * @brief Issues a Letter of Acceptance (PDF + personalised email) when a manuscript
 *        is sent to production (or accepted, configurable).
 */

namespace APP\plugins\generic\acceptanceLetter;

use APP\core\Application;
use APP\decision\Decision;
use APP\plugins\generic\acceptanceLetter\classes\AcceptanceLetterHandler;
use APP\plugins\generic\acceptanceLetter\classes\Defaults;
use APP\plugins\generic\acceptanceLetter\classes\LetterRepository;
use APP\plugins\generic\acceptanceLetter\classes\LetterService;
use APP\plugins\generic\acceptanceLetter\classes\migration\AcceptanceLetterMigration;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\Event;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\RedirectAction;
use PKP\observers\events\DecisionAdded;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\security\Role;

class AcceptanceLetterPlugin extends GenericPlugin
{
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        if (!$success || !$this->getEnabled($mainContextId)) {
            return $success;
        }

        Hook::add('LoadHandler', $this->setPageHandler(...));
        Hook::add('TemplateManager::setupBackendPage', $this->addMenuItem(...));
        Event::listen(DecisionAdded::class, $this->onDecisionAdded(...));

        return $success;
    }

    public function getDisplayName()
    {
        return __('plugins.generic.acceptanceLetter.displayName');
    }

    public function getDescription()
    {
        return __('plugins.generic.acceptanceLetter.description');
    }

    public function getInstallMigration()
    {
        return new AcceptanceLetterMigration();
    }

    public function service(): LetterService
    {
        return new LetterService($this, new LetterRepository());
    }

    // ------------------------------------------------------------------
    // Automatic trigger
    // ------------------------------------------------------------------

    /**
     * Runs after the editorial decision has been fully recorded. Must never break the decision.
     */
    public function onDecisionAdded(DecisionAdded $event): void
    {
        try {
            $context = $event->context;
            $contextId = (int) $context->getId();
            if (!$this->getEnabled($contextId)) {
                return;
            }

            $service = $this->service();
            $settings = $service->settings($contextId);
            $wanted = $settings['trigger'] === Defaults::TRIGGER_ACCEPT
                ? [Decision::ACCEPT, Decision::SKIP_EXTERNAL_REVIEW]
                : [Decision::SEND_TO_PRODUCTION];

            if (!in_array($event->decisionType->getDecision(), $wanted, true)) {
                return;
            }

            $service->issue($event->submission, $context, 'auto', true);
        } catch (\Throwable $e) {
            error_log('[acceptanceLetter] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        }
    }

    // ------------------------------------------------------------------
    // Pages, menu, plugin actions
    // ------------------------------------------------------------------

    public function setPageHandler(string $hookName, array $args): bool
    {
        if ($args[0] === 'acceptanceLetter') {
            $handler = &$args[3];
            $handler = new AcceptanceLetterHandler($this);

            return Hook::ABORT;
        }

        return Hook::CONTINUE;
    }

    public function addMenuItem(string $hookName, array $args = []): bool
    {
        try {
            $request = Application::get()->getRequest();
            $context = $request->getContext();
            if (!$context || !$request->getUser()) {
                return Hook::CONTINUE;
            }
            $router = $request->getRouter();
            $handler = $router->getHandler();
            $roles = $handler ? (array) $handler->getAuthorizedContextObject(Application::ASSOC_TYPE_USER_ROLES) : [];
            if (!array_intersect([Role::ROLE_ID_MANAGER, Role::ROLE_ID_SITE_ADMIN], $roles)) {
                return Hook::CONTINUE;
            }

            $templateMgr = TemplateManager::getManager($request);
            $menu = (array) $templateMgr->getState('menu');
            if (!$menu) {
                return Hook::CONTINUE;
            }
            $menu['acceptanceLetters'] = [
                'name' => __('plugins.generic.acceptanceLetter.menu'),
                'url' => $router->url($request, null, 'acceptanceLetter', 'index'),
                'isCurrent' => $router->getRequestedPage($request) === 'acceptanceLetter',
            ];
            $templateMgr->setState(['menu' => $menu]);
        } catch (\Throwable $e) {
            error_log('[acceptanceLetter] menu: ' . $e->getMessage());
        }

        return Hook::CONTINUE;
    }

    public function getActions($request, $actionArgs)
    {
        $router = $request->getRouter();
        $actions = [];
        if ($this->getEnabled()) {
            $actions[] = new LinkAction(
                'letters',
                new RedirectAction($router->url($request, null, 'acceptanceLetter', 'index')),
                __('plugins.generic.acceptanceLetter.letters'),
                null
            );
            $actions[] = new LinkAction(
                'settings',
                new RedirectAction($router->url($request, null, 'acceptanceLetter', 'settings')),
                __('manager.plugins.settings'),
                null
            );
        }

        return array_merge($actions, parent::getActions($request, $actionArgs));
    }
}
