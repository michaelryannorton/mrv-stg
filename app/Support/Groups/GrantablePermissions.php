<?php

namespace App\Support\Groups;

/**
 * The permissions an administrator can give a person on top of their roles, from the person's screen under Users.
 * Only names listed here can be given or taken back that way; every other permission a person holds is left alone.
 */
class GrantablePermissions
{
    public const NAMES = [GroupRules::SET_ACCESS, GroupRules::USE_WAIVERS, GroupRules::NOTE_ATTENDANCE];
}
