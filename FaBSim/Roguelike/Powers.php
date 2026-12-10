<?php

function FaBRoguelikePowerCards(int $player): array {
    return array_values(array_filter(GetArena($player), fn($card) =>
        empty($card->removed) && isset(FaBRoguelikeLegacyContent()['powers'][$card->CardID])));
}

function FaBRoguelikePowerCount(int $player, string $id): int {
    return count(array_filter(FaBRoguelikePowerCards($player), fn($card) => $card->CardID === $id));
}

function FaBRoguelikeIsBloodstone(string $id): bool {
    return in_array($id, ['rogue611', 'rogue612', 'rogue613', 'rogue614', 'rogue615', 'rogue616'], true);
}

function FaBRoguelikeEquipPowers(int $player, array $powers): void {
    $copyable = array_values(array_filter($powers, fn($id) => !FaBRoguelikeIsBloodstone($id)
        && !in_array($id, ['rogue604', 'rogue609', 'rogue708'], true)));
    $cypherEquipped = false;
    foreach ($powers as $id) {
        if ($id === 'rogue604') {
            if ($cypherEquipped) continue;
            $cypherEquipped = true;
        }
        if ($id === 'rogue708' && $copyable) $id = $copyable[EngineRandomInt(0, count($copyable) - 1)];
        AddArena($player, CardID: $id, Owner: $player, Controller: $player);
        if ($id === 'rogue609' && intval(GetHealth($player)) <= 10) AddHealth($player, intval(GetHealth($player)) + 5);
    }
}

function FaBRoguelikeRestoreEquipment(int $player): void {
    $occupied = [];
    foreach (GetEquipment($player) as $card) {
        if (empty($card->removed)) $occupied[FaBRoguelikeGearSlot($card->CardID)] = true;
    }
    $weaponHands = 0;
    foreach (GetWeapons($player) as $card) {
        if (empty($card->removed)) $weaponHands += FaBRoguelikeGearSlot($card->CardID) === 'Two hands' ? 2 : 1;
    }
    $options = [];
    foreach (GetGraveyard($player) as $card) {
        if (!empty($card->removed) || !FaBHasType($card, 'Equipment')) continue;
        $slot = FaBRoguelikeGearSlot($card->CardID);
        if ($slot !== '' && !isset($occupied[$slot]) && ($slot !== 'Off-Hand' || $weaponHands < 2)) $options[] = $card->CardID;
    }
    if ($options) AddEquipment($player, CardID: $options[EngineRandomInt(0, count($options) - 1)], Owner: $player, Controller: $player);
}

function FaBRoguelikePowersStartTurn(int $player): void {
    FaBRoguelikeMasksStartTurn($player);
    foreach (FaBRoguelikePowerCards($player) as $power) {
        switch ($power->CardID) {
            case 'rogue602':
                FaBRoguelikeRestoreEquipment($player);
                break;
            case 'rogue603':
                AddHand($player, 'crouching_tiger');
                break;
            case 'rogue606':
            case 'rogue610':
                if (FaBHandCount($player)) DecisionQueueController::AddDecision($player, 'CUSTOM', 'FAB_ROGUE_POWER_HAND|' . $power->CardID, 1, '', 1);
                break;
            case 'rogue608':
                if (!FaBChoiceRefs($player, 'Arena', ['base' => 'gold'])) FaBHVYToken($player, 'gold');
                break;
            case 'rogue701':
                $cards = count(FaBChoiceRefs($player, 'Deck')) + count(FaBChoiceRefs($player, 'Graveyard'));
                AddResources($player, intval(GetResources($player)) + intdiv($cards, 10));
                break;
            case 'rogue801':
                $hand = array_values(array_filter(GetHand($player), fn($card) => empty($card->removed)));
                if ($hand) AddHand($player, $hand[EngineRandomInt(0, count($hand) - 1)]->CardID);
                break;
            case 'rogue804':
                $pool = ['rogue601', 'rogue602', 'rogue603', 'rogue605', 'rogue606', 'rogue607', 'rogue608', 'rogue610'];
                AddArena($player, CardID: $pool[EngineRandomInt(0, count($pool) - 1)], Owner: $player, Controller: $player);
                break;
            case 'rogue806':
                $top = array_slice(FaBChoiceRefs($player, 'Deck'), 0, 4);
                $uids = array_map(fn($ref) => intval(FaBIdentityFromMZ($ref)['object']->UniqueID), $top);
                foreach ($uids as $uid) FaBMoveUID($uid, 'Banish', $player);
                if (!FaBChoiceRefs($player, 'Deck')) FaBWTRAddEffect($player, 'ROGUE_BLASMOPHET', 5);
                break;
            case 'rogue807':
                DoDrawCard($player, 1);
                break;
        }
    }
}

function FaBRoguelikeRegisterPowerHandlers(array &$handlers): void {
    $handlers['FAB_ROGUE_POWER_HAND'] = function ($player, $parts, $lastDecision) {
        $refs = FaBChoiceRefs($player, 'Hand');
        if (!$refs) return;
        $bottom = ($parts[0] ?? '') === 'rogue606';
        DecisionQueueController::AddDecision($player, $bottom ? 'MZMAYCHOOSE' : 'MZCHOOSE', implode('&', $refs),
            0, $bottom ? 'Seeker_Knapsack_bottom_a_card' : 'Deck_of_Cards_copy_a_card');
        DecisionQueueController::AddDecision($player, 'CUSTOM', 'FAB_ROGUE_POWER_CHOSEN|' . intval($bottom), 0);
    };
    $handlers['FAB_ROGUE_POWER_CHOSEN'] = function ($player, $parts, $lastDecision) {
        $chosen = FaBIdentityFromMZ((string)$lastDecision);
        if (!$chosen || $chosen['player'] !== intval($player) || $chosen['zone'] !== 'Hand') return;
        if (!empty($parts[0])) {
            FaBMoveUID(intval($chosen['object']->UniqueID), 'Deck', intval($player));
            DoDrawCard($player, 1);
        } else {
            AddDeck($player, $chosen['object']->CardID);
            FaBShuffleDeck($player);
        }
    };
}

function FaBRoguelikePowersEndTurn(int $player): void {
    // Sutcliffe's Design (Viserai): if you played 2 or more non-attack action cards this turn, create a Runechant token.
    if (FaBRoguelikeHasMask($player, 'sutcliffes_design') && FaBARCEffect($player, 'ROGUE_MASK_NAAS') >= 2) FaBWTRCreateArena($player, 'runechant', true);
    $count = FaBRoguelikePowerCount($player, 'rogue703');
    for ($i = 0; $i < $count; ++$i) {
        $grave = array_values(array_filter(GetGraveyard($player), fn($card) => empty($card->removed)));
        foreach ($grave as $card) {
            $keep = !FaBHasType($card, 'Equipment') && !FaBWTRIsWeapon($card) && EngineRandomInt(0, 1) === 0;
            FaBMoveUID(intval($card->UniqueID), $keep ? 'Deck' : 'Banish', $player);
        }
        FaBShuffleDeck($player);
    }
}

function FaBRoguelikePowersPlayed(int $player, object $card, string $from): void {
    $attack = FaBWTRIsAttackAction($card);
    $action = FaBHasType($card, 'Action');
    $seed = $from === 'Arsenal' ? FaBRoguelikePowerCount($player, 'rogue706') : 0;
    if ($seed) DoDrawCard($player, $seed);
    if ($attack) {
        for ($i = FaBRoguelikePowerCount($player, 'rogue704'); $i > 0; --$i) AddBanish($player, $card->CardID);
    }
    if (intval(CardPitch($card->CardID)) === 2 && $action && !$attack) {
        $bell = FaBRoguelikePowerCount($player, 'rogue702');
        if ($bell) FaBWTRAddEffect($player, 'NEXT_ATTACK', 2 * $bell);
    }
    if (!$action && !FaBWTRIsWeapon($card)) {
        $tome = FaBRoguelikePowerCount($player, 'rogue607');
        if ($tome) FaBWTRAddEffect($player, 'NEXT_ATTACK', $tome);
    }
    FaBRoguelikeMasksPlayed($player, $card, $from);
}

function FaBRoguelikeAttackPower(int $player, object $attack): int {
    $points = FaBARCEffect($player, 'ROGUE_WHETSTONE') + FaBARCEffect($player, 'ROGUE_BLASMOPHET');
    foreach (FaBLiveSeats() as $seat) {
        if ($seat !== $player && FaBRoguelikeHero($seat) === 'rogue018') ++$points;
    }
    $action = FaBWTRIsAttackAction($attack);
    $bloodstone = false;
    foreach (FaBRoguelikePowerCards($player) as $power) {
        $bloodstone = $bloodstone || FaBRoguelikeIsBloodstone($power->CardID);
        $points += match ($power->CardID) {
            'rogue603' => $attack->CardID === 'crouching_tiger' ? 1 : 0,
            'rogue702' => $action && intval(CardPitch($attack->CardID)) === 2 ? 2 : 0,
            'rogue704' => $action ? max(0, count(FaBChoiceRefs($player, 'Banish', ['base' => FaBWTRBase($attack->CardID)])) - 1) : 0,
            'rogue707' => FaBRoguelikeAttackKeywords($attack),
            'rogue711' => 2 * intdiv(count(FaBChoiceRefs($player, 'Pitch')), 2),
            'rogue802' => $action ? 1 : 0,
            'rogue805' => count(FaBChoiceRefs($player, 'Graveyard', ['type' => 'Equipment'])),
            default => 0,
        };
    }
    if ($bloodstone) {
        $life = intval(GetHealth($player));
        $points += $life === 1 ? 2 : ($life >= 2 && $life <= 5 ? 1 : 0);
    }
    $points += FaBRoguelikeMasksPower($player, $attack);
    return $points;
}

function FaBRoguelikeMagnifyingGlass(int $player, object $attack, int $netGain): int {
    $copies = FaBRoguelikePowerCount($player, 'rogue705');
    if (!$copies || (FaBWTRIsAttackAction($attack) && FaBCRUCount($player, 'CHOKESLAM'))) return 0;
    // Earthlore Whetstone grants a separate +1 for each draw. Direct buffs,
    // such as Lightning Press, each carry their own power tag on the attack.
    $gains = FaBARCEffect($player, 'ROGUE_WHETSTONE');
    $remaining = $netGain - $gains;
    $suppressed = 0;
    foreach ((array)$attack->TurnEffects as $tag) {
        if (str_starts_with($tag, 'WTR_POWER:')) {
            $amount = intval(substr($tag, 10));
            $remaining -= $amount;
            if ($amount > 0) ++$gains;
        }
        if (str_starts_with($tag, 'CRU_SUPPRESS_POWER:') && FaBWTRIsAttackAction($attack)
            && FaBCRUCount($player, 'SNAG')) {
            $remaining += intval(substr($tag, 19));
            ++$suppressed;
        }
    }
    return $copies * (max(0, $gains - $suppressed) + intval($netGain > 0 && $remaining > 0));
}

function FaBRoguelikeAttackKeywords(object $attack): int {
    $keywords = array_map('strtolower', (array)CardCard_keywords($attack->CardID));
    foreach (['GO_AGAIN' => 'go again', 'DOMINATE' => 'dominate', 'OVERPOWER' => 'overpower'] as $tag => $keyword) {
        if (in_array($tag, (array)($attack->TurnEffects ?? []), true)) $keywords[] = $keyword;
    }
    return $keywords ? count(array_unique($keywords)) : 0;
}

function FaBRoguelikePowersAttack(int $player, object $attack, int $defender): void {
    $ordinal = FaBCRUCount($player, 'ATTACKS');
    $rose = FaBRoguelikePowerCount($player, 'rogue605');
    if ($rose && ($ordinal === 1 || $ordinal === 2)) FaBWTRTag($attack, 'WTR_POWER:' . ($rose * ($ordinal === 1 ? 2 : -2)));
    $ward = FaBRoguelikePowerCount($defender, 'rogue709');
    if ($ward && (FaBGetState()['attackTarget']['type'] ?? 'HERO') === 'HERO' && !FaBARCEffect($defender, 'ROGUE_WARD_USED')) {
        FaBWTRAddEffect($defender, 'ROGUE_WARD_USED', 1);
        FaBWTRTag($attack, 'WTR_POWER:' . (-2 * $ward));
    }
    // Boss's Read (Uzuri): the first attack against you each turn has -1 power.
    if (FaBRoguelikeHasMask($defender, 'bosss_read') && (FaBGetState()['attackTarget']['type'] ?? 'HERO') === 'HERO' && !FaBARCEffect($defender, 'ROGUE_MASK_READ')) {
        FaBWTRAddEffect($defender, 'ROGUE_MASK_READ', 1);
        FaBWTRTag($attack, 'WTR_POWER:-1');
    }
    if (FaBWTRIsAttackAction($attack) && FaBRoguelikePowerCount($player, 'rogue710')) {
        FaBWTRTag($attack, intval(CardCost($attack->CardID)) < 2 ? 'GO_AGAIN' : 'DOMINATE');
    }
    FaBRoguelikeMasksAttack($player, $attack);
}

// Shiyana's masks: effects carried from faces she wore in earlier lands. Only the human seat wears masks.
function FaBRoguelikeHasMask(int $player, string $id): bool {
    return $player === 1 && in_array($id, (array)(FaBGetState()['roguelikeMasks'] ?? []), true);
}

function FaBRoguelikeIsWeaponAttack(object $attack): bool {
    return FaBWTRIsWeapon($attack) || intval(FaBObjectCounters($attack)['WEAPON_UID'] ?? 0) > 0;
}

function FaBRoguelikeMasksAttack(int $player, object $attack): void {
    // Second Strike (Dorinthea): your first weapon attack each match gets go again.
    if (FaBRoguelikeHasMask($player, 'second_strike') && FaBRoguelikeIsWeaponAttack($attack)) {
        $state = FaBGetState();
        if (empty($state['roguelikeMaskSecondStrike'])) {
            $state['roguelikeMaskSecondStrike'] = true;
            FaBSetState($state);
            FaBWTRTag($attack, 'GO_AGAIN');
        }
    }
    // Lion's Charge (Boltyn): marks your first attack each turn; the power check looks at its defenders.
    if (FaBRoguelikeHasMask($player, 'lions_charge') && !FaBARCEffect($player, 'ROGUE_MASK_LION')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_LION', 1);
        FaBWTRTag($attack, 'ROGUE_MASK_LION');
    }
    // Unseen Blade (Arakni): your first attack each match can't be defended by equipment.
    if (FaBRoguelikeHasMask($player, 'unseen_blade')) {
        $state = FaBGetState();
        if (empty($state['roguelikeMaskUnseen'])) {
            $state['roguelikeMaskUnseen'] = true;
            FaBSetState($state);
            FaBWTRTag($attack, 'ROGUE_MASK_UNSEEN');
        }
    }
    // Fang's masks look at whether the defending hero was marked when the attack was made.
    if ((FaBRoguelikeHasMask($player, 'fealty') || FaBRoguelikeHasMask($player, 'dragons_due'))
        && FaBHNTMarked(FaBDefaultDefender($player))) FaBWTRTag($attack, 'ROGUE_MASK_MARKED');
    $basePower = intval(CardPower($attack->CardID));
    // Blasmophet's Weight (Levia): your attacks with 6 or more power get dominate.
    if (FaBRoguelikeHasMask($player, 'blasmophets_weight') && $basePower >= 6) FaBWTRTag($attack, 'DOMINATE');
    // Showstopper (Bravo): your attack action cards with cost 3 or more get dominate.
    if (FaBRoguelikeHasMask($player, 'showstopper') && FaBWTRIsAttackAction($attack) && intval(CardCost($attack->CardID)) >= 3) FaBWTRTag($attack, 'DOMINATE');
    // Alluring Strike (Nuu): your first attack each turn can't be defended by blue cards.
    if (FaBRoguelikeHasMask($player, 'alluring_strike') && !FaBARCEffect($player, 'ROGUE_MASK_ALLURE')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_ALLURE', 1);
        FaBWTRTag($attack, 'ROGUE_MASK_NOBLUE');
    }
    // Piercing Wind (Benji): your first attack each turn with 2 or less power can't be defended by cards from hand.
    if (FaBRoguelikeHasMask($player, 'piercing_wind') && $basePower <= 2 && !FaBARCEffect($player, 'ROGUE_MASK_WIND')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_WIND', 1);
        FaBWTRTag($attack, 'ROGUE_MASK_NOHAND');
    }
    // Wrecking Ball (Betsy): your attacks with cost 3 or more get overpower.
    if (FaBRoguelikeHasMask($player, 'wrecking_ball') && intval(CardCost($attack->CardID)) >= 3) FaBWTRTag($attack, 'OVERPOWER');
}

function FaBRoguelikeMasksHit(int $player, object $attack): void {
    // Ironsong Echo (Dorinthea): the first time your weapon attack hits each turn, your next attack this turn gets +1 power.
    if (FaBRoguelikeHasMask($player, 'ironsong_echo') && FaBRoguelikeIsWeaponAttack($attack)
        && !FaBARCEffect($player, 'ROGUE_MASK_IRONSONG')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_IRONSONG', 1);
        FaBWTRAddEffect($player, 'NEXT_ATTACK', 1);
    }
    // Sellsword's Pay (Kassai): the first time your weapon hits each turn, create a Copper token.
    if (FaBRoguelikeHasMask($player, 'sellswords_pay') && FaBRoguelikeIsWeaponAttack($attack) && !FaBARCEffect($player, 'ROGUE_MASK_PAY')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_PAY', 1);
        FaBHVYToken($player, 'copper', 1, $player, false);
    }
    // Mugenshi Discipline (Katsu) remembers that you've hit this turn.
    FaBWTRAddEffect($player, 'ROGUE_MASK_HIT', 1);
    // Calm Before the Storm (Katsu): the first time your attack action card hits each turn, draw a card if you hold a card with cost 0.
    if (FaBRoguelikeHasMask($player, 'calm_before_the_storm') && FaBWTRIsAttackAction($attack) && !FaBARCEffect($player, 'ROGUE_MASK_CALM')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_CALM', 1);
        $zero = array_filter(FaBChoiceRefs($player, 'Hand'), fn($ref) => intval(CardCost(FaBIdentityFromMZ($ref)['object']->CardID ?? '')) === 0);
        if ($zero) DoDrawCard($player, 1);
    }
    // Contract Scout (Arakni): the first time you hit the opposing hero each turn, banish the top card of their deck.
    if (FaBRoguelikeHasMask($player, 'contract_scout') && !FaBARCEffect($player, 'ROGUE_MASK_SCOUT')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_SCOUT', 1);
        $target = FaBDefaultDefender($player);
        $top = FaBChoiceRefs($target, 'Deck')[0] ?? null;
        if ($top !== null) FaBMoveChoice($target, $top, 'Deck', 'Banish');
    }
    // Dragon's Due (Fang): whenever you hit a marked hero, create a Quicken token.
    if (FaBRoguelikeHasMask($player, 'dragons_due') && in_array('ROGUE_MASK_MARKED', (array)($attack->TurnEffects ?? []), true)) {
        FaBHVYToken($player, 'quicken', 1, $player, false);
    }
}

function FaBRoguelikeMasksPower(int $player, object $attack): int {
    $points = 0;
    // Champion's Purse (Olympia): your attacks get +1 power while you control 2 or more Gold tokens.
    if (FaBRoguelikeHasMask($player, 'champions_purse') && count(array_filter(explode('&', FaBHVYGold($player)))) >= 2) ++$points;
    $base = intval(CardPower($attack->CardID));
    // Redeemed Hunger (Levia): your attacks with 6 or more power get +1 power.
    if (FaBRoguelikeHasMask($player, 'redeemed_hunger') && $base >= 6) ++$points;
    // Light Feet (Benji): your attacks with 2 or less base power get +1 power.
    if (FaBRoguelikeHasMask($player, 'light_feet') && $base <= 2) ++$points;
    // Star of the Show (Bravo): your attack action cards with cost 3 or more get +1 power.
    if (FaBRoguelikeHasMask($player, 'star_of_the_show') && FaBWTRIsAttackAction($attack) && intval(CardCost($attack->CardID)) >= 3) ++$points;
    // Mugenshi Discipline (Katsu): your attack action cards with cost 0 get +1 power if you've hit this turn.
    if (FaBRoguelikeHasMask($player, 'mugenshi_discipline') && FaBWTRIsAttackAction($attack) && intval(CardCost($attack->CardID)) === 0 && FaBARCEffect($player, 'ROGUE_MASK_HIT')) ++$points;
    // Fealty (Fang): your attacks against a marked hero get +1 power.
    if (FaBRoguelikeHasMask($player, 'fealty') && in_array('ROGUE_MASK_MARKED', (array)($attack->TurnEffects ?? []), true)) ++$points;
    // Lion's Charge (Boltyn): +1 while your first attack this turn is defended by an attack action card.
    if (in_array('ROGUE_MASK_LION', (array)($attack->TurnEffects ?? []), true)) {
        $link = intval($attack->ChainLink ?? FaBGetState()['chainLink'] ?? 0);
        foreach (FaBLiveSeats() as $seat) foreach (FaBChoiceRefs($seat, 'CombatChain') as $ref) {
            $card = FaBIdentityFromMZ($ref)['object'] ?? null;
            if ($card && ($card->Role ?? '') === 'DEFENSE' && intval($card->ChainLink ?? 0) === $link && FaBWTRIsAttackAction($card)) { ++$points; break 2; }
        }
    }
    return $points;
}

function FaBRoguelikeMasksWagerWon(int $player): void {
    // Prized Fighter (Olympia): the first time each turn your attack wins a wager, create a Gold token.
    if (FaBRoguelikeHasMask($player, 'prized_fighter') && !FaBARCEffect($player, 'ROGUE_MASK_PRIZED')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_PRIZED', 1);
        FaBHVYToken($player, 'gold', 1, $player, false);
    }
}

// Start-of-match masks: a token in play before the first turn.
function FaBRoguelikeMasksSetup(int $player): void {
    foreach (['hand_of_sol' => 'courage', 'heralds_ward' => 'spectral_shield', 'born_fighting' => 'might', 'old_money' => 'gold', 'hush_money' => 'gold', 'hype' => 'quicken', 'emissarys_spark' => 'embodiment_of_lightning', 'candlehold_bloom' => 'embodiment_of_earth'] as $mask => $token) {
        if (FaBRoguelikeHasMask($player, $mask)) FaBWTRCreateArena($player, $token, true);
    }
    // Rekindled (Fai): start each match with a random red card from your deck in your hand.
    if (FaBRoguelikeHasMask($player, 'rekindled')) {
        $reds = array_values(array_filter(FaBChoiceRefs($player, 'Deck'),
            fn($ref) => intval(CardPitch(FaBIdentityFromMZ($ref)['object']->CardID ?? '')) === 1));
        if ($reds) FaBMoveChoice($player, $reds[EngineRandomInt(0, count($reds) - 1)], 'Deck', 'Hand');
    }
    // Spare Circuits (Data Doll): start each match with 2 random tokens from Quicken, Might, Vigor and Gold.
    if (FaBRoguelikeHasMask($player, 'spare_circuits')) {
        $tokens = ['quicken', 'might', 'vigor', 'gold'];
        for ($i = 0; $i < 2; ++$i) FaBWTRCreateArena($player, $tokens[EngineRandomInt(0, 3)], true);
    }
    // Runic Reservoir (Viserai): start each match with 2 Runechant tokens.
    if (FaBRoguelikeHasMask($player, 'runic_reservoir')) { FaBWTRCreateArena($player, 'runechant', true); FaBWTRCreateArena($player, 'runechant', true); }
    // Glacial Footing (Oldhim): start each match with a Frostbite token under the opponent's control.
    if (FaBRoguelikeHasMask($player, 'glacial_footing')) foreach (FaBOpponents($player) as $opponent) FaBWTRCreateArena($opponent, 'frostbite', true, $player);
    // Tiger's Stance (Zen): start each match with a Crouching Tiger in your hand.
    if (FaBRoguelikeHasMask($player, 'tigers_stance')) AddHand($player, 'crouching_tiger');
    // Head Start (Dash): start each match with an extra card in hand.
    if (FaBRoguelikeHasMask($player, 'head_start')) DoDrawCard($player, 1);
    // Loaded Quiver (Azalea): start each match with a random card from your deck in your arsenal.
    if (FaBRoguelikeHasMask($player, 'loaded_quiver') && FaBELEArsenalSpace($player)) {
        $deck = FaBChoiceRefs($player, 'Deck');
        if ($deck) FaBMoveChoice($player, $deck[EngineRandomInt(0, count($deck) - 1)], 'Deck', 'Arsenal');
    }
}

function FaBRoguelikeMasksPrevent(int $player, int $amount): int {
    // Radiant Veil (Prism): the first time each turn you would be dealt 3 or more damage, prevent 1 of it.
    if ($amount >= 3 && FaBRoguelikeHasMask($player, 'radiant_veil') && !FaBARCEffect($player, 'ROGUE_MASK_VEIL')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_VEIL', 1);
        return $amount - 1;
    }
    return $amount;
}

function FaBRoguelikeMasksDiscardSix(int $player): void {
    // Runt's Fury (Kayo): the first time you discard a card with 6 or more power each turn, create a Might token.
    if (FaBRoguelikeHasMask($player, 'runts_fury') && !FaBARCEffect($player, 'ROGUE_MASK_RUNT')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_RUNT', 1);
        FaBHVYToken($player, 'might', 1, $player, false);
    }
}

function FaBRoguelikeMasksGoldDestroyed(int $player): void {
    // All In (Betsy): the first time each turn you destroy a Gold token, your next attack this turn gets +2 power.
    if (FaBRoguelikeHasMask($player, 'all_in') && !FaBARCEffect($player, 'ROGUE_MASK_ALLIN')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_ALLIN', 1);
        FaBWTRAddEffect($player, 'NEXT_ATTACK', 2);
    }
}

function FaBRoguelikeMasksPlayed(int $player, object $card, string $from = ''): void {
    // Overclock (Dash): the first time you play a card with cost 3 or more each turn, gain 1 resource.
    if (FaBRoguelikeHasMask($player, 'overclock') && intval(CardCost($card->CardID)) >= 3 && !FaBARCEffect($player, 'ROGUE_MASK_OVERCLOCK')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_OVERCLOCK', 1);
        AddResources($player, intval(GetResources($player)) + 1);
    }
    // Evo Recall (Teklovossen): the first time each turn you play a card from your banished zone, draw a card.
    if ($from === 'Banish' && FaBRoguelikeHasMask($player, 'evo_recall') && !FaBARCEffect($player, 'ROGUE_MASK_RECALL')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_RECALL', 1);
        DoDrawCard($player, 1);
    }
    $attackAction = FaBWTRIsAttackAction($card);
    $naa = FaBHasType($card, 'Action') && !$attackAction;
    $opponentsTurn = intval(GetTurnPlayer()) !== $player;
    FaBWTRAddEffect($player, 'ROGUE_MASK_PLAYS', 1);
    if ($naa) FaBWTRAddEffect($player, 'ROGUE_MASK_NAAS', 1);
    // Shooting Star (Aurora): when you play your second card each turn, create an Embodiment of Lightning token.
    if (FaBRoguelikeHasMask($player, 'shooting_star') && FaBARCEffect($player, 'ROGUE_MASK_PLAYS') === 2) FaBWTRCreateArena($player, 'embodiment_of_lightning', true);
    // Rosetta Thorn (Briar): the second time you play a non-attack action card each turn, create an Embodiment of Lightning token.
    if ($naa && FaBRoguelikeHasMask($player, 'rosetta_thorn') && FaBARCEffect($player, 'ROGUE_MASK_NAAS') === 2) FaBWTRCreateArena($player, 'embodiment_of_lightning', true);
    // Bramble Spark (Briar): once per turn, your attack action card gets +1 power if you've played a non-attack action card this turn.
    if ($attackAction && FaBRoguelikeHasMask($player, 'bramble_spark') && FaBARCEffect($player, 'ROGUE_MASK_NAAS') && !FaBARCEffect($player, 'ROGUE_MASK_BRAMBLE')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_BRAMBLE', 1);
        FaBWTRTag($card, 'WTR_POWER:1');
    }
    // Embra's Bargain (Chane): whenever you play a non-attack action card, lose 1 life.
    if ($naa && FaBRoguelikeHasMask($player, 'embras_bargain')) FaBARCLoseLife($player, 1, $player);
    // Flowing Strikes (Zen): after you play a 0-cost attack, your next attack this turn costs 1 less.
    if ($attackAction && FaBRoguelikeHasMask($player, 'flowing_strikes')) {
        $state = FaBGetState(); $flow = intval($state['roguelikeMaskFlow'][(string)$player] ?? -1);
        $state['roguelikeMaskFlow'][(string)$player] = intval(CardCost($card->CardID)) === 0 ? intval(GetTurnNumber()) : -1;
        FaBSetState($state);
    }
    $instant = FaBHasType($card, 'Instant');
    // Static Discharge (Oscilio): whenever you play an instant during the opponent's turn, deal 1 arcane damage to them.
    if ($instant && $opponentsTurn && FaBRoguelikeHasMask($player, 'static_discharge')) foreach (FaBOpponents($player) as $opponent) FaBARCDealArcane($player, $opponent, 1);
    // Constant Current (Oscilio): the first time each turn you play an instant, draw a card.
    if ($instant && FaBRoguelikeHasMask($player, 'constant_current') && !FaBARCEffect($player, 'ROGUE_MASK_CURRENT')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_CURRENT', 1);
        DoDrawCard($player, 1);
    }
    $blue = intval(CardPitch($card->CardID)) === 3;
    // Stormbind (Iyslander): whenever you play a blue card during the opponent's turn, create a Frostbite token under their control.
    if ($blue && $opponentsTurn && FaBRoguelikeHasMask($player, 'stormbind')) foreach (FaBOpponents($player) as $opponent) FaBWTRCreateArena($opponent, 'frostbite', true, $player);
    // Frozen Reflexes (Iyslander): the first time each turn you play a blue card during the opponent's turn, draw a card.
    if ($blue && $opponentsTurn && FaBRoguelikeHasMask($player, 'frozen_reflexes') && !FaBARCEffect($player, 'ROGUE_MASK_FROZEN')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_FROZEN', 1);
        DoDrawCard($player, 1);
    }
    if ($from === 'Arsenal') {
        // Huntress's Eye (Lexi): your attacks played from arsenal get +1 power.
        if ($attackAction && FaBRoguelikeHasMask($player, 'huntresss_eye')) FaBWTRTag($card, 'WTR_POWER:1');
        // Frostbite Volley (Lexi): whenever you play a card from arsenal, create a Frostbite token under the opponent's control.
        if (FaBRoguelikeHasMask($player, 'frostbite_volley')) foreach (FaBOpponents($player) as $opponent) FaBWTRCreateArena($opponent, 'frostbite', true, $player);
    }
    // Winter's Wail (Oldhim): your first defense reaction each turn gets +1 defense.
    if (FaBHasType($card, 'Defense Reaction') && FaBRoguelikeHasMask($player, 'winters_wail') && !FaBARCEffect($player, 'ROGUE_MASK_WAIL')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_WAIL', 1);
        FaBWTRTag($card, 'WTR_DEFENSE:1');
    }
    // Mercenary's Aim (Azalea): cards you play from arsenal get +1 power.
    if ($from === 'Arsenal' && FaBRoguelikeHasMask($player, 'mercenarys_aim') && FaBWTRIsAttackAction($card)) FaBWTRTag($card, 'WTR_POWER:1');
    if (!FaBHasType($card, 'Action') || FaBWTRIsAttackAction($card) || FaBARCEffect($player, 'ROGUE_MASK_NAA')) return;
    // The first non-attack action card each turn (Court's Patience has already made it cheaper).
    FaBWTRAddEffect($player, 'ROGUE_MASK_NAA', 1);
    // Lordling's Flame (Kano): deal 1 arcane damage to the opposing hero.
    if (FaBRoguelikeHasMask($player, 'lordlings_flame')) foreach (FaBOpponents($player) as $opponent) FaBARCDealArcane($player, $opponent, 1);
}

function FaBRoguelikeMasksPitched(int $player, string $cardID): void {
    // Esteemed Magnate (Teklovossen): the first time you pitch a blue card during your turn, draw a card.
    if (FaBRoguelikeHasMask($player, 'esteemed_magnate') && intval(CardPitch($cardID)) === 3 && intval(GetTurnPlayer()) === $player
        && !FaBARCEffect($player, 'ROGUE_MASK_MAGNATE')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_MAGNATE', 1);
        DoDrawCard($player, 1);
    }
    // Phoenix Ember (Fai): the first time you pitch a red card each turn, gain 1 resource.
    if (FaBRoguelikeHasMask($player, 'phoenix_ember') && intval(CardPitch($cardID)) === 1 && !FaBARCEffect($player, 'ROGUE_MASK_EMBER')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_EMBER', 1);
        AddResources($player, intval(GetResources($player)) + 1);
    }
}

function FaBRoguelikeMasksCost(int $player, string $cardID, bool $ability): int {
    if (empty(FaBGetState()['roguelikeMasks'])) return 0;
    // Red Desert Edge (Kassai): once you've drawn a card during your turn, your weapon attacks cost 1 less.
    if ($ability) return -intval(FaBRoguelikeHasMask($player, 'red_desert_edge') && FaBHasType($cardID, 'Weapon') && FaBARCEffect($player, 'ROGUE_MASK_DREW'));
    $naa = FaBHasType($cardID, 'Action') && !FaBHasType($cardID, 'Attack');
    // Embra's Bargain (Chane): your non-attack action cards cost 1 less.
    $discount = intval($naa && FaBRoguelikeHasMask($player, 'embras_bargain'));
    // Flowing Strikes (Zen): after a 0-cost attack, your next attack this turn costs 1 less.
    $discount += intval(FaBHasType($cardID, 'Attack') && FaBRoguelikeHasMask($player, 'flowing_strikes')
        && intval(FaBGetState()['roguelikeMaskFlow'][(string)$player] ?? -1) === intval(GetTurnNumber()));
    // Court's Patience (Kano): your first non-attack action card each turn costs 1 less.
    return -$discount - intval(FaBRoguelikeHasMask($player, 'courts_patience') && FaBHasType($cardID, 'Action') && !FaBHasType($cardID, 'Attack')
        && !FaBARCEffect($player, 'ROGUE_MASK_NAA'));
}

function FaBRoguelikeMasksBlockLegal(int $defender, object $card): bool {
    $attack = FaBFindUID(intval(FaBGetState()['attackUID'] ?? 0));
    if (!$attack) return true;
    $tags = (array)($attack['object']->TurnEffects ?? []);
    // Unseen Blade (Arakni): equipment can't defend the tagged attack.
    if (FaBHasType($card, 'Equipment') && in_array('ROGUE_MASK_UNSEEN', $tags, true)) return false;
    // Alluring Strike (Nuu): blue cards can't defend the tagged attack.
    if (intval(CardPitch($card->CardID)) === 3 && in_array('ROGUE_MASK_NOBLUE', $tags, true)) return false;
    // Piercing Wind (Benji): cards from hand can't defend the tagged attack.
    $found = FaBFindUID(intval($card->UniqueID ?? 0));
    if ($found && $found['zone'] === 'Hand' && in_array('ROGUE_MASK_NOHAND', $tags, true)) return false;
    return true;
}

function FaBRoguelikeMasksBoosted(int $player): void {
    // Nitro Boost (Maxx): whenever you banish the top card of your deck by boosting, your next attack this turn gets +1 power.
    if (FaBRoguelikeHasMask($player, 'nitro_boost')) FaBWTRAddEffect($player, 'NEXT_ATTACK', 1);
}

function FaBRoguelikeMasksTokenCreated(int $player, string $id, ?int $owner): void {
    // Harbinger's Growth (Florian): the first time you create an aura token each turn, create an extra copy of it.
    if (FaBHasType($id, 'Aura') && FaBRoguelikeHasMask($player, 'harbingers_growth') && !FaBARCEffect($player, 'ROGUE_MASK_GROWTH')) {
        FaBWTRAddEffect($player, 'ROGUE_MASK_GROWTH', 1);
        FaBWTRCreateArena($player, $id, true, $owner);
    }
    // Duplicator (Data Doll): the first time you create a token each turn, create an extra copy of it.
    if (!FaBRoguelikeHasMask($player, 'duplicator') || FaBARCEffect($player, 'ROGUE_MASK_DUPLICATOR')) return;
    FaBWTRAddEffect($player, 'ROGUE_MASK_DUPLICATOR', 1);
    FaBWTRCreateArena($player, $id, true, $owner);
}

function FaBRoguelikeMasksStartTurn(int $player): void {
    if (empty(FaBGetState()['roguelikeMasks']) || $player !== 1) return;
    // Blood Offering (Vynnset): at the start of your turn, if you have more than 5 life, lose 1 life and create a Runechant token.
    if (FaBRoguelikeHasMask($player, 'blood_offering') && intval(GetHealth($player)) > 5) {
        FaBARCLoseLife($player, 1, $player);
        FaBWTRCreateArena($player, 'runechant', true);
    }
    // Disciple of Pain (Chane): at the start of your turn, if you have more than 5 life, lose 1 life and draw a card.
    if (FaBRoguelikeHasMask($player, 'disciple_of_pain') && intval(GetHealth($player)) > 5) {
        FaBARCLoseLife($player, 1, $player);
        DoDrawCard($player, 1);
    }
    // Ledger of Ancestry (Enigma): at the start of your turn, if you control no Spectral Shield, create one.
    if (FaBRoguelikeHasMask($player, 'ledger_of_ancestry') && !FaBChoiceRefs($player, 'Arena', ['base' => 'spectral_shield'])) {
        FaBWTRCreateArena($player, 'spectral_shield', true);
    }
}

// Moves of cards between zones, for masks that care about auras, banishing and the like.
function FaBRoguelikeMasksMoved(int $from_player, object $card, string $from, string $to): void {
    if (empty(FaBGetState()['roguelikeMasks'])) return;
    if ($from === 'Arena' && $to === 'Graveyard' && FaBHasType($card, 'Aura')) {
        // Passing Spirits (Enigma): the first time each turn an aura you control is destroyed, draw a card.
        if (FaBRoguelikeHasMask($from_player, 'passing_spirits') && !FaBARCEffect($from_player, 'ROGUE_MASK_SPIRITS')) {
            FaBWTRAddEffect($from_player, 'ROGUE_MASK_SPIRITS', 1);
            DoDrawCard($from_player, 1);
        }
        // Every Leaf Must Fall (Florian): whenever an aura you control is destroyed, gain 1 life.
        if (FaBRoguelikeHasMask($from_player, 'every_leaf_must_fall')) FaBCRUGainLife($from_player, 1);
    }
    // Sinner's Reward (Vynnset): the first time each turn a card is banished from your hand, gain 1 resource.
    if ($from === 'Hand' && $to === 'Banish' && FaBRoguelikeHasMask($from_player, 'sinners_reward') && !FaBARCEffect($from_player, 'ROGUE_MASK_SINNER')) {
        FaBWTRAddEffect($from_player, 'ROGUE_MASK_SINNER', 1);
        AddResources($from_player, intval(GetResources($from_player)) + 1);
    }
    // Sustained Patron (Nuu): whenever a card is banished from the opponent's deck, gain 1 life.
    if ($from === 'Deck' && $to === 'Banish') foreach (FaBOpponents($from_player) as $seat) {
        if (FaBRoguelikeHasMask($seat, 'sustained_patron')) FaBCRUGainLife($seat, 1);
    }
}

function FaBRoguelikeMasksGainedLife(int $player, int $amount): void {
    // Thorn of the Rose (Verdance): whenever you gain life during your turn, deal 1 arcane damage to the opposing hero.
    if ($amount > 0 && intval(GetTurnPlayer()) === $player && FaBRoguelikeHasMask($player, 'thorn_of_the_rose')) {
        foreach (FaBOpponents($player) as $opponent) FaBARCDealArcane($player, $opponent, 1);
    }
}
