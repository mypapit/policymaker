<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);

/*
 * The only place the release and build numbers live. Raise APP_BUILD for every
 * published change and APP_VERSION for every release, then update CHANGELOG.md.
 */
const APP_VERSION = '2.2.0';
const APP_BUILD = 4;

function app_version_label(): string
{
    return APP_VERSION . ' (build ' . APP_BUILD . ')';
}
