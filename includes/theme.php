<?php

function luxThemeColorTokens(): string
{
    return '--lux-primary:#0369a1'
        . ';--lux-primary-rgb:3, 105, 161'
        . ';--lux-primary-hover:#075985'
        . ';--lux-primary-soft:rgba(3, 105, 161, 0.12)'
        . ';--lux-primary-ink:#075985'
        . ';--lux-primary-contrast:#ffffff';
}

function luxThemeVariablesForCompany(int $companyId): string
{
    return luxThemeColorTokens();
}
