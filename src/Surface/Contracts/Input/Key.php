<?php

namespace Surface\Contracts\Input;

/**
 * A key by where it sits on the keyboard, named as the W3C UI Events `code` names it: the key in
 * the place of the US layout's W is KEY_W on every layout. What a key types is text, which is
 * reported apart from keys.
 */
enum Key: string
{
    case KEY_A = 'KeyA';
    case KEY_B = 'KeyB';
    case KEY_C = 'KeyC';
    case KEY_D = 'KeyD';
    case KEY_E = 'KeyE';
    case KEY_F = 'KeyF';
    case KEY_G = 'KeyG';
    case KEY_H = 'KeyH';
    case KEY_I = 'KeyI';
    case KEY_J = 'KeyJ';
    case KEY_K = 'KeyK';
    case KEY_L = 'KeyL';
    case KEY_M = 'KeyM';
    case KEY_N = 'KeyN';
    case KEY_O = 'KeyO';
    case KEY_P = 'KeyP';
    case KEY_Q = 'KeyQ';
    case KEY_R = 'KeyR';
    case KEY_S = 'KeyS';
    case KEY_T = 'KeyT';
    case KEY_U = 'KeyU';
    case KEY_V = 'KeyV';
    case KEY_W = 'KeyW';
    case KEY_X = 'KeyX';
    case KEY_Y = 'KeyY';
    case KEY_Z = 'KeyZ';
    case DIGIT_0 = 'Digit0';
    case DIGIT_1 = 'Digit1';
    case DIGIT_2 = 'Digit2';
    case DIGIT_3 = 'Digit3';
    case DIGIT_4 = 'Digit4';
    case DIGIT_5 = 'Digit5';
    case DIGIT_6 = 'Digit6';
    case DIGIT_7 = 'Digit7';
    case DIGIT_8 = 'Digit8';
    case DIGIT_9 = 'Digit9';
    case F1 = 'F1';
    case F2 = 'F2';
    case F3 = 'F3';
    case F4 = 'F4';
    case F5 = 'F5';
    case F6 = 'F6';
    case F7 = 'F7';
    case F8 = 'F8';
    case F9 = 'F9';
    case F10 = 'F10';
    case F11 = 'F11';
    case F12 = 'F12';
    case ARROW_UP = 'ArrowUp';
    case ARROW_DOWN = 'ArrowDown';
    case ARROW_LEFT = 'ArrowLeft';
    case ARROW_RIGHT = 'ArrowRight';
    case SPACE = 'Space';
    case ENTER = 'Enter';
    case ESCAPE = 'Escape';
    case TAB = 'Tab';
    case BACKSPACE = 'Backspace';
    case DELETE = 'Delete';
    case INSERT = 'Insert';
    case HOME = 'Home';
    case END = 'End';
    case PAGE_UP = 'PageUp';
    case PAGE_DOWN = 'PageDown';
    case CAPS_LOCK = 'CapsLock';
    case SHIFT_LEFT = 'ShiftLeft';
    case SHIFT_RIGHT = 'ShiftRight';
    case CONTROL_LEFT = 'ControlLeft';
    case CONTROL_RIGHT = 'ControlRight';
    case ALT_LEFT = 'AltLeft';
    case ALT_RIGHT = 'AltRight';
    case META_LEFT = 'MetaLeft';
    case META_RIGHT = 'MetaRight';
    case MINUS = 'Minus';
    case EQUAL = 'Equal';
    case BRACKET_LEFT = 'BracketLeft';
    case BRACKET_RIGHT = 'BracketRight';
    case BACKSLASH = 'Backslash';
    case SEMICOLON = 'Semicolon';
    case QUOTE = 'Quote';
    case BACKQUOTE = 'Backquote';
    case COMMA = 'Comma';
    case PERIOD = 'Period';
    case SLASH = 'Slash';
    case INTL_BACKSLASH = 'IntlBackslash';
    case NUMPAD_0 = 'Numpad0';
    case NUMPAD_1 = 'Numpad1';
    case NUMPAD_2 = 'Numpad2';
    case NUMPAD_3 = 'Numpad3';
    case NUMPAD_4 = 'Numpad4';
    case NUMPAD_5 = 'Numpad5';
    case NUMPAD_6 = 'Numpad6';
    case NUMPAD_7 = 'Numpad7';
    case NUMPAD_8 = 'Numpad8';
    case NUMPAD_9 = 'Numpad9';
    case NUMPAD_DIVIDE = 'NumpadDivide';
    case NUMPAD_MULTIPLY = 'NumpadMultiply';
    case NUMPAD_SUBTRACT = 'NumpadSubtract';
    case NUMPAD_ADD = 'NumpadAdd';
    case NUMPAD_ENTER = 'NumpadEnter';
    case NUMPAD_DECIMAL = 'NumpadDecimal';
    case NUMPAD_EQUAL = 'NumpadEqual';
    case PRINT_SCREEN = 'PrintScreen';
    case SCROLL_LOCK = 'ScrollLock';
    case PAUSE = 'Pause';
    case NUM_LOCK = 'NumLock';
    case CONTEXT_MENU = 'ContextMenu';

    /**
     * The key for a Linux key code, as linux/input-event-codes.h numbers it: the code the kernel's
     * input devices report, and the X11 and Wayland key codes less 8. Null for a key this enum does
     * not name.
     */
    public static function fromLinux(int $code): ?self
    {
        return match($code) {
            1 => self::ESCAPE,
            2 => self::DIGIT_1, 3 => self::DIGIT_2, 4 => self::DIGIT_3, 5 => self::DIGIT_4, 6 => self::DIGIT_5,
            7 => self::DIGIT_6, 8 => self::DIGIT_7, 9 => self::DIGIT_8, 10 => self::DIGIT_9, 11 => self::DIGIT_0,
            12 => self::MINUS,
            13 => self::EQUAL,
            14 => self::BACKSPACE,
            15 => self::TAB,
            16 => self::KEY_Q, 17 => self::KEY_W, 18 => self::KEY_E, 19 => self::KEY_R, 20 => self::KEY_T,
            21 => self::KEY_Y, 22 => self::KEY_U, 23 => self::KEY_I, 24 => self::KEY_O, 25 => self::KEY_P,
            26 => self::BRACKET_LEFT,
            27 => self::BRACKET_RIGHT,
            28 => self::ENTER,
            29 => self::CONTROL_LEFT,
            30 => self::KEY_A, 31 => self::KEY_S, 32 => self::KEY_D, 33 => self::KEY_F, 34 => self::KEY_G,
            35 => self::KEY_H, 36 => self::KEY_J, 37 => self::KEY_K, 38 => self::KEY_L,
            39 => self::SEMICOLON,
            40 => self::QUOTE,
            41 => self::BACKQUOTE,
            42 => self::SHIFT_LEFT,
            43 => self::BACKSLASH,
            44 => self::KEY_Z, 45 => self::KEY_X, 46 => self::KEY_C, 47 => self::KEY_V, 48 => self::KEY_B,
            49 => self::KEY_N, 50 => self::KEY_M,
            51 => self::COMMA,
            52 => self::PERIOD,
            53 => self::SLASH,
            54 => self::SHIFT_RIGHT,
            55 => self::NUMPAD_MULTIPLY,
            56 => self::ALT_LEFT,
            57 => self::SPACE,
            58 => self::CAPS_LOCK,
            59 => self::F1, 60 => self::F2, 61 => self::F3, 62 => self::F4, 63 => self::F5,
            64 => self::F6, 65 => self::F7, 66 => self::F8, 67 => self::F9, 68 => self::F10,
            69 => self::NUM_LOCK,
            70 => self::SCROLL_LOCK,
            71 => self::NUMPAD_7, 72 => self::NUMPAD_8, 73 => self::NUMPAD_9,
            74 => self::NUMPAD_SUBTRACT,
            75 => self::NUMPAD_4, 76 => self::NUMPAD_5, 77 => self::NUMPAD_6,
            78 => self::NUMPAD_ADD,
            79 => self::NUMPAD_1, 80 => self::NUMPAD_2, 81 => self::NUMPAD_3, 82 => self::NUMPAD_0,
            83 => self::NUMPAD_DECIMAL,
            86 => self::INTL_BACKSLASH,
            87 => self::F11,
            88 => self::F12,
            96 => self::NUMPAD_ENTER,
            97 => self::CONTROL_RIGHT,
            98 => self::NUMPAD_DIVIDE,
            99 => self::PRINT_SCREEN,
            100 => self::ALT_RIGHT,
            102 => self::HOME,
            103 => self::ARROW_UP,
            104 => self::PAGE_UP,
            105 => self::ARROW_LEFT,
            106 => self::ARROW_RIGHT,
            107 => self::END,
            108 => self::ARROW_DOWN,
            109 => self::PAGE_DOWN,
            110 => self::INSERT,
            111 => self::DELETE,
            117 => self::NUMPAD_EQUAL,
            119 => self::PAUSE,
            125 => self::META_LEFT,
            126 => self::META_RIGHT,
            127 => self::CONTEXT_MENU,
            default => null,
        };
    }

    /**
     * The key for a macOS virtual key code, as HIToolbox's Events.h numbers it: the key code macOS's
     * key events carry.
     * Help is the key in Insert's place, Keypad Clear the key in Num Lock's, and ISO Section the
     * key beside left Shift on an ISO keyboard. Null for a key this enum does not name.
     */
    public static function fromDarwin(int $code): ?self
    {
        return match($code) {
            0x00 => self::KEY_A, 0x01 => self::KEY_S, 0x02 => self::KEY_D, 0x03 => self::KEY_F,
            0x04 => self::KEY_H, 0x05 => self::KEY_G, 0x06 => self::KEY_Z, 0x07 => self::KEY_X,
            0x08 => self::KEY_C, 0x09 => self::KEY_V, 0x0A => self::INTL_BACKSLASH, 0x0B => self::KEY_B,
            0x0C => self::KEY_Q, 0x0D => self::KEY_W, 0x0E => self::KEY_E, 0x0F => self::KEY_R,
            0x10 => self::KEY_Y, 0x11 => self::KEY_T,
            0x12 => self::DIGIT_1, 0x13 => self::DIGIT_2, 0x14 => self::DIGIT_3, 0x15 => self::DIGIT_4,
            0x16 => self::DIGIT_6, 0x17 => self::DIGIT_5, 0x18 => self::EQUAL, 0x19 => self::DIGIT_9,
            0x1A => self::DIGIT_7, 0x1B => self::MINUS, 0x1C => self::DIGIT_8, 0x1D => self::DIGIT_0,
            0x1E => self::BRACKET_RIGHT, 0x1F => self::KEY_O, 0x20 => self::KEY_U, 0x21 => self::BRACKET_LEFT,
            0x22 => self::KEY_I, 0x23 => self::KEY_P, 0x24 => self::ENTER, 0x25 => self::KEY_L,
            0x26 => self::KEY_J, 0x27 => self::QUOTE, 0x28 => self::KEY_K, 0x29 => self::SEMICOLON,
            0x2A => self::BACKSLASH, 0x2B => self::COMMA, 0x2C => self::SLASH, 0x2D => self::KEY_N,
            0x2E => self::KEY_M, 0x2F => self::PERIOD, 0x30 => self::TAB, 0x31 => self::SPACE,
            0x32 => self::BACKQUOTE, 0x33 => self::BACKSPACE, 0x35 => self::ESCAPE,
            0x36 => self::META_RIGHT, 0x37 => self::META_LEFT, 0x38 => self::SHIFT_LEFT,
            0x39 => self::CAPS_LOCK, 0x3A => self::ALT_LEFT, 0x3B => self::CONTROL_LEFT,
            0x3C => self::SHIFT_RIGHT, 0x3D => self::ALT_RIGHT, 0x3E => self::CONTROL_RIGHT,
            0x41 => self::NUMPAD_DECIMAL, 0x43 => self::NUMPAD_MULTIPLY, 0x45 => self::NUMPAD_ADD,
            0x47 => self::NUM_LOCK, 0x4B => self::NUMPAD_DIVIDE, 0x4C => self::NUMPAD_ENTER,
            0x4E => self::NUMPAD_SUBTRACT, 0x51 => self::NUMPAD_EQUAL,
            0x52 => self::NUMPAD_0, 0x53 => self::NUMPAD_1, 0x54 => self::NUMPAD_2, 0x55 => self::NUMPAD_3,
            0x56 => self::NUMPAD_4, 0x57 => self::NUMPAD_5, 0x58 => self::NUMPAD_6, 0x59 => self::NUMPAD_7,
            0x5B => self::NUMPAD_8, 0x5C => self::NUMPAD_9,
            0x60 => self::F5, 0x61 => self::F6, 0x62 => self::F7, 0x63 => self::F3, 0x64 => self::F8,
            0x65 => self::F9, 0x67 => self::F11, 0x6D => self::F10, 0x6E => self::CONTEXT_MENU,
            0x6F => self::F12, 0x72 => self::INSERT, 0x73 => self::HOME, 0x74 => self::PAGE_UP,
            0x75 => self::DELETE, 0x76 => self::F4, 0x77 => self::END, 0x78 => self::F2,
            0x79 => self::PAGE_DOWN, 0x7A => self::F1,
            0x7B => self::ARROW_LEFT, 0x7C => self::ARROW_RIGHT, 0x7D => self::ARROW_DOWN, 0x7E => self::ARROW_UP,
            default => null,
        };
    }
}
