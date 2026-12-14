<?php
/**
 * Copyright (C) 2026 Alliance.biz.
 * Licensed under the GNU General Public License version 2 or later.
 */

namespace Alliance\CrmEvent\Compat;

defined('ABSPATH') || exit;

class Application
{
    private const MESSAGES_KEY = 'messages';

    public Input $input;
    private State $state;
    private array $messages = array();

    public function __construct()
    {
        $this->input = Input::fromRequest();
        $this->state = new State();
    }

    public function enqueueMessage(string $message, string $type = 'message'): void
    {
        $this->messages[] = array('text' => $message, 'type' => $type);
    }

    /** Messages queued this request plus any carried over from a redirect; reading clears the carried-over ones. */
    public function pullMessages(): array
    {
        $stored = $this->state->get(self::MESSAGES_KEY);
        if (is_array($stored) && $stored) {
            $this->state->set(self::MESSAGES_KEY, null);
        } else {
            $stored = array();
        }
        $all = array_merge($stored, $this->messages);
        $this->messages = array();

        return $all;
    }

    /** Persists queued messages so they survive the redirect that follows a controller task. */
    public function persistMessages(): void
    {
        if (!$this->messages) {
            return;
        }
        $stored = $this->state->get(self::MESSAGES_KEY);
        $this->state->set(self::MESSAGES_KEY, array_merge(is_array($stored) ? $stored : array(), $this->messages));
        $this->messages = array();
    }

    public function setUserState(string $key, $value): void
    {
        $this->state->set($key, $value);
    }

    public function getUserState(string $key)
    {
        return $this->state->get($key);
    }

    public function getIdentity(): \stdClass
    {
        $user = wp_get_current_user();
        $identity = new \stdClass();
        $identity->guest = !$user->exists();
        $identity->id = (int) $user->ID;
        $identity->email = $user->exists() ? (string) $user->user_email : '';
        $identity->name = $user->exists() ? (string) $user->display_name : '';

        return $identity;
    }
}
