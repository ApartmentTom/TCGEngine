<?php

require_once __DIR__ . '/Content.php';
require_once __DIR__ . '/Powers.php';

const FAB_ROGUELIKE_DRAW = 5; // FaBSim uses seat IDs 1–4 for winners.

function FaBRoguelikeStalemate(array $state): bool {
    if (empty($state['roguelikeRun']) || $state['window'] !== 'ACTION' || $state['combatOpen']
        || $state['pendingPayment'] !== null || !empty($state['nextTurnEffects'])
        || FaBStackTop() !== null || FaBHasPendingDecision()) return false;

    if (FaBRoguelikeRangerStalemate()) return true;
    foreach (FaBLiveSeats() as $seat) {
        if (intval(GetResources($seat)) > 0 || intval(GetChi($seat)) > 0 || FaBWTREffects($seat)) return false;
        foreach (['Hand', 'Deck', 'Arsenal', 'Pitch', 'Banish', 'Soul', 'Temp', 'Inventory'] as $zone) {
            if (FaBChoiceRefs($seat, $zone)) return false;
        }
        // Prove exhaustion only for sources whose remaining abilities are known
        // to need cards or resources. Other sources may make next turn playable.
        foreach (['Hero' => ['fai', 'rogue014'], 'Weapons' => ['searing_emberblade'],
            'Equipment' => ['ironrot_plate'], 'Arena' => ['rogue606']] as $zone => $inertCards) {
            foreach (FaBChoiceRefs($seat, $zone) as $ref) {
                if (!in_array(FaBIdentityFromMZ($ref)['object']->CardID, $inertCards, true)) return false;
            }
        }
    }
    return true;
}

function FaBRoguelikeRangerStalemate(): bool {
    if ((GetHero(1)[0]->CardID ?? '') !== 'lexi' || FaBRoguelikeHero(2) !== 'rogue016') return false;
    $arsenal = FaBChoiceRefs(1, 'Arsenal');
    if (count($arsenal) !== 1 || !FaBHasType(FaBIdentityFromMZ($arsenal[0])['object'], 'Defense Reaction')
        || FaBELEArsenalSpace(1)) return false;

    $support = ['weave_lightning', 'over_flex', 'read_the_glide_path', 'electrify', 'lightning_press',
        'release_the_tension', 'take_aim', 'ice_quake'];
    foreach ([1, 2] as $seat) {
        $permanents = ['Weapons' => $seat === 1 ? ['voltaire_strike_twice', 'death_dealer'] : ['red_liner'],
            'Equipment' => ['ironrot_plate'], 'Arena' => ['rogue701', 'rogue705', 'rogue807']];
        foreach ($permanents as $zone => $inertCards) {
            foreach (FaBChoiceRefs($seat, $zone) as $ref) {
                if (!in_array(FaBIdentityFromMZ($ref)['object']->CardID, $inertCards, true)) return false;
            }
        }
        $zones = ['Hand', 'Deck', 'Pitch', 'Banish', 'Soul', 'Temp', 'Inventory'];
        if ($seat === 2) $zones[] = 'Arsenal';
        foreach ($zones as $zone) {
            foreach (FaBChoiceRefs($seat, $zone) as $ref) {
                $card = FaBIdentityFromMZ($ref)['object'];
                if ($seat === 1 && $zone !== 'Banish' && FaBHasType($card, 'Arrow')) continue;
                if (!in_array(FaBWTRBase($card->CardID), $support, true)) return false;
            }
        }
    }
    return true;
}

// Encounter-only card definitions live outside the constructed deck catalog.
function FaBRoguelikeRegisterCards(): void {
    global $nameData, $typesData, $healthData, $intelligenceData, $powerData, $rarityData;
    global $functional_textData, $functional_text_plainData, $type_textData;
    foreach (FaBRoguelikeLegacyDecks()['encounters'] as $id => [$name, $health, $intellect, $class]) {
        $nameData[$id] = $name;
        $typesData[$id] = [$class, 'Hero'];
        $healthData[$id] = $health;
        $intelligenceData[$id] = $intellect;
    }
    if (FaBRoguelikeContentPack1Enabled()) {
        foreach (FaBRoguelikeWorldData()['opponents'] as $id => $opponent) {
            if (!isset($opponent['intellect'])) continue;
            $nameData[$id] = $opponent['name'];
            $typesData[$id] = array_merge($opponent['traits'] ?? [], [$opponent['class'], 'Hero']);
            $healthData[$id] = $opponent['health'];
            $intelligenceData[$id] = $opponent['intellect'];
            if (isset($opponent['rules'])) {
                $functional_textData[$id] = $functional_text_plainData[$id] = $opponent['rules'];
                $type_textData[$id] = implode(' ', $typesData[$id]);
            }
            if (isset($opponent['art'])) FaBRoguelikeMonsterArt($id, $opponent['art']);
        }
    }
    foreach (['rogue002' => ['Tusk', 2], 'rogue005' => ['Greater Tusk', 4], 'rogue032' => ['Shock and Claw', 2]] as $id => [$name, $power]) {
        $nameData[$id] = $name;
        $typesData[$id] = $id === 'rogue032' ? ['Elemental', 'Draconic', 'Weapon', 'Claw', '2H'] : ['Weapon', 'Horn', '2H'];
        $powerData[$id] = $power;
    }
    foreach (FaBRoguelikeLegacyContent()['powers'] as $id => $power) {
        $nameData[$id] = $power['name'];
        $typesData[$id] = ['Power'];
        $rarityData[$id] = $power['rarity'];
        $functional_textData[$id] = $functional_text_plainData[$id] = $power['text'];
    }
}

// Monster encounters borrow a real card's art: copy it under the monster's own id once it has been downloaded.
function FaBRoguelikeMonsterArt(string $id, string $art): void {
    foreach (['WebpImages', 'concat'] as $folder) {
        $dir = dirname(__DIR__) . '/' . $folder . '/';
        if (!file_exists($dir . $id . '.webp') && file_exists($dir . $art . '.webp') && is_writable($dir)) @copy($dir . $art . '.webp', $dir . $id . '.webp');
    }
}

function FaBRoguelikeHero(int $player): string {
    $hero = GetHero($player)[0] ?? null;
    if ($hero === null || !str_starts_with($hero->CardID, 'rogue') || HasNoAbilities($hero)) return '';
    return $hero->CardID;
}

function FaBRoguelikeSetup(int $player): void {
    switch (FaBRoguelikeHero($player)) {
        case 'rogue016':
            AddHand($player, 'searing_shot_red');
            break;
        case 'rogue037':
            AddArsenal($player, CardID: 'sink_below_red', Owner: $player, Controller: $player, FaceDown: 1);
            break;
        case 'rogue043':
            AddArsenal($player, CardID: 'boulder_trap_yellow', Owner: $player, Controller: $player, FaceDown: 0);
            break;
        case 'rogue048':
            if (!FaBChoiceRefs($player, 'Hand', ['base' => 'cast_bones'])) {
                $ref = FaBChoiceRefs($player, 'Deck', ['base' => 'cast_bones'])[0] ?? '';
                if ($ref !== '') FaBMoveUID(FaBPENUID($ref), 'Hand', $player);
            }
            break;
    }
}

function FaBRoguelikeRandomDiscard(int $player, object $discarded): void {
    if (FaBRoguelikeHero($player) !== 'rogue042' || FaBHVYOwnedPower($player, $discarded) < 6) return;
    $ref = FaBChoiceRefs($player, 'Equipment', ['base' => 'hide_tanner'])[0] ?? '';
    if ($ref === '' || HasNoAbilities(FaBIdentityFromMZ($ref)['object'])) return;
    FaBMONDestroy(FaBPENUID($ref));
    FaBHVYToken($player, 'might', 2, $player, false);
}

function FaBRoguelikeIntellectModifier(int $player): int {
    if (FaBRoguelikeHero($player) !== 'rogue037') return 0;
    return -min(2, FaBGetState()['roguelikeEncounter']['oracleTurns'] ?? 0);
}

function FaBRoguelikeSurajOpening(int $player): void {
    // Keep his opening hand size, but supply the attack and spell if he spent either defending.
    $opening = ['destructive_deliberation_red', 'zap_red'];
    foreach ($opening as $card) {
        $hand = array_filter(GetHand($player), fn($object) => is_object($object) && empty($object->removed));
        $heldCounts = array_count_values(array_column($hand, 'CardID'));
        if (isset($heldCounts[$card])) continue;
        $incoming = null;
        foreach (GetDeck($player) as $object) {
            if (is_object($object) && empty($object->removed) && $object->CardID === $card) {
                $incoming = intval($object->UniqueID);
                break;
            }
        }
        if ($incoming === null) continue;
        // Exchange a low-pitch card first so he can still pay for the attack.
        usort($hand, fn($a, $b) => intval(CardPitch($a->CardID)) <=> intval(CardPitch($b->CardID)));
        foreach ($hand as $held) {
            if (in_array($held->CardID, $opening, true) && $heldCounts[$held->CardID] === 1) continue;
            FaBMoveUID(intval($held->UniqueID), 'Deck', $player);
            FaBMoveUID($incoming, 'Hand', $player);
            break;
        }
    }
}

function FaBRoguelikeBoneseerRitual(int $player): void {
    $refs = array_slice(FaBChoiceRefs($player, 'Deck'), 0, 3);
    if (!$refs) return;
    FaBRevealChoices($player, implode('&', $refs));
    $cards = array_map(fn($ref) => FaBIdentityFromMZ($ref)['object'], $refs);
    usort($cards, fn($a, $b) => FaBBotKeepValue($b, $player) <=> FaBBotKeepValue($a, $player));
    FaBMoveUID(intval(array_shift($cards)->UniqueID), 'Hand', $player);
    if (!$cards) return;
    usort($cards, fn($a, $b) => intval(CardPitch($b->CardID)) <=> intval(CardPitch($a->CardID)));
    $pitched = FaBMoveUID(intval(array_shift($cards)->UniqueID), 'Pitch', $player);
    if ($pitched !== null) {
        AddResources($player, intval(GetResources($player)) + FaBMONPitchValue($player, $pitched->CardID), 'PITCH');
        FaBRunSourceMacro('CardPitched', $player, $pitched->CardID, ['mzID' => FaBDTDSource(intval($pitched->UniqueID))]);
    }
    if ($cards) FaBARCToDeck($player, intval($cards[0]->UniqueID), false);
}

function FaBRoguelikeCost(int $player, string $cardID, bool $ability): int {
    $turnPlayer = intval(GetTurnPlayer());
    $cost = $turnPlayer !== $player && FaBRoguelikeHero($turnPlayer) === 'rogue024' ? 1 : 0;
    if (function_exists('FaBRoguelikeMasksCost')) $cost += FaBRoguelikeMasksCost($player, $cardID, $ability);
    if ($ability) return $cost - FaBRoguelikePowerCount($player, 'rogue803');
    return $cost - intval(FaBRoguelikeHero($player) === 'rogue030' && FaBWTRBase($cardID) === 'pummel');
}

function FaBRoguelikeStartTurn(int $player): void {
    $opponent = FaBDefaultDefender($player);
    switch (FaBRoguelikeHero($player)) {
        case 'rogue036':
            FaBRoguelikeBoneseerRitual($player);
            break;
        case 'rogue037':
            $state = FaBGetState();
            $turns = ($state['roguelikeEncounter']['oracleTurns'] ?? 0) + 1;
            $state['roguelikeEncounter']['oracleTurns'] = $turns;
            FaBSetState($state);
            if ($turns === 1) FaBRoguelikeSurajOpening($player);
            if ($turns <= 2 && function_exists('SetFlashMessage')) {
                SetFlashMessage('Suraj will draw up to ' . (5 - $turns) . ' intellect at the end of this turn.');
            }
            break;
        case 'rogue038':
            AddHand($player, 'gore_belching_red');
            break;
        case 'rogue043':
            $state = FaBGetState();
            $turns = ($state['roguelikeEncounter']['wranglerTurns'] ?? 0) + 1;
            $state['roguelikeEncounter']['wranglerTurns'] = $turns;
            FaBSetState($state);
            if ($turns === 2) {
                $trap = FaBChoiceRefs($player, 'Arsenal', ['base' => 'boulder_trap'])[0] ?? '';
                if ($trap !== '') FaBMoveUID(FaBPENUID($trap), 'Graveyard', $player);
            }
            break;
        case 'rogue040':
            $state = FaBGetState();
            $turns = ($state['roguelikeEncounter']['stampedeTurns'] ?? 0) + 1;
            $charging = $turns % 2 === 1;
            $interrupted = !empty($state['roguelikeEncounter']['stampedeInterrupted']);
            $state['roguelikeEncounter']['stampedeTurns'] = $turns;
            $state['roguelikeEncounter']['stampedeCharged'] = $charging && !$interrupted;
            unset($state['roguelikeEncounter']['stampedeInterrupted']);
            FaBSetState($state);
            if (function_exists('SetFlashMessage')) {
                SetFlashMessage(match (true) {
                    !$charging => 'The Stampede Alpha prepares its next charge. Hit it on your turn to stop the bonus.',
                    $interrupted => 'Your hit broke the Stampede Alpha’s charge.',
                    default => 'The Stampede Alpha charges. Its first attack gets +3 power.',
                });
            }
            break;
        case 'rogue034':
            if (!empty(FaBGetState()['roguelikeEncounter']['strixScattered'])) FaBWTRAddEffect($player, 'NO_GO_AGAIN');
            break;
        case 'rogue035':
            $state = FaBGetState();
            $state['roguelikeEncounter']['rekvasTurns'] = ($state['roguelikeEncounter']['rekvasTurns'] ?? 0) + 1;
            FaBSetState($state);
            if ($state['roguelikeEncounter']['rekvasTurns'] % 2 === 0 && function_exists('SetFlashMessage')) {
                SetFlashMessage('The Rek’vas flares its hood. Its first attack is venomous.');
            }
            break;
        case 'rogue018':
            FaBHVYToken($player, 'embodiment_of_earth');
            break;
        case 'rogue010':
            FaBHVYToken($player, 'runechant', 2);
            break;
        case 'rogue015':
            AddHand($player, 'crouching_tiger');
            break;
        case 'rogue017':
            AddHand($player, 'gorganian_tome');
            DoDrawCard($player, 1);
            break;
        case 'rogue021':
            AddHand($player, 'smash_with_big_tree_red');
            AddResources($player, intval(GetResources($player)) + 2);
            break;
        case 'rogue022':
            AddHealth($player, intval(GetHealth($player)) + FaBMONBloodDebt($opponent));
            AddBanish($opponent, 'ghostly_visit_red');
            break;
        case 'rogue028':
            FaBHVYToken($player, 'spectral_shield');
            break;
        // Monster encounters.
        case 'rogue155':
            $top = array_slice(array_values(array_filter(GetDeck($player), fn($card) => is_object($card) && empty($card->removed))), 0, 3);
            $reds = count(array_filter($top, fn($card) => intval(CardPitch($card->CardID)) === 1));
            if (function_exists('SetFlashMessage')) SetFlashMessage('Dracona Optimai reveals ' . implode(', ', array_map(fn($card) => CardName($card->CardID), $top)) . '.');
            if ($reds) FaBARCDealArcane($player, $opponent, $reds);
            break;
        case 'rogue156':
            AddHand($player, 'crouching_tiger');
            break;
        case 'rogue157':
            FaBHVYToken($player, 'spectral_shield');
            break;
        case 'rogue159':
            FaBHVYToken($player, 'golden_cog');
            break;
        case 'rogue160':
            $items = min(2, count(FaBChoiceRefs($player, 'Arena', ['type' => 'Item'])));
            for ($i = 0; $i < $items; ++$i) {
                $top = FaBChoiceRefs($opponent, 'Deck')[0] ?? null;
                if ($top !== null) FaBMoveChoice($opponent, $top, 'Deck', 'Graveyard');
            }
            break;
        case 'rogue167':
            FaBWTRCreateArena($opponent, 'frostbite', true, $player);
            break;
        case 'rogue169':
            FaBCRUGainLife($player, 1);
            break;
    }
}

function FaBRoguelikePlayed(int $player, object $card): void {
    $hero = FaBRoguelikeHero($player);
    if ($hero === 'rogue025') AddResources($player, intval(GetResources($player)) + 1);
    if ($hero === 'rogue031' && FaBELEElement($card, 'Lightning')) AddActionPoints($player, intval(GetActionPoints($player)) + 1);
    if ($hero === 'rogue168' && FaBELEElement($card, 'Lightning')) FaBARCDealArcane($player, FaBDefaultDefender($player), 1);
    if (FaBRoguelikeHero(FaBDefaultDefender($player)) === 'rogue026' && !FaBWTRIsWeapon($card) && !FaBHasType($card, 'Equipment')) {
        FaBHVYToken($player, 'gold', max(1, intval(CardCost($card->CardID))));
    }
}

function FaBRoguelikeAttack(int $player, object $attack): void {
    $hero = FaBRoguelikeHero($player);
    $state = FaBGetState();
    $encounter = $state['roguelikeEncounter'] ?? [];
    if (FaBCRUCount($player, 'ATTACKS') === 1) {
        if ($hero === 'rogue037' && ($encounter['oracleTurns'] ?? 0) === 1) FaBWTRTag($attack, 'GO_AGAIN');
        if ($hero === 'rogue040' && !empty($encounter['stampedeCharged'])) FaBWTRTag($attack, 'WTR_POWER:3');
        if ($hero === 'rogue047' && !FaBHasKeyword($attack, 'Wager') && FaBFaiHeroHit()) {
            FaBHVYWager($player, intval($attack->UniqueID), intval($state['defender']), ['vigor']);
        }
    }
    if (($encounter['act'] ?? '') === 'savage_lands') {
        if (in_array($hero, ['rogue004', 'rogue033'], true) && empty($encounter['opened'])) {
            $state['roguelikeEncounter']['opened'] = true;
            FaBSetState($state);
            if ($hero === 'rogue033') {
                FaBWTRTag($attack, 'ROGUE_BLOODROT');
                if (function_exists('SetFlashMessage')) SetFlashMessage('The raider’s opening attack carries Bloodrot.');
            } elseif (!empty($encounter['washedScent'])) {
                FaBWTRTag($attack, 'WTR_POWER:-2');
            }
        }
        if ($hero === 'rogue035' && ($encounter['rekvasTurns'] ?? 1) % 2 === 0 && FaBCRUCount($player, 'ATTACKS') === 1) {
            FaBWTRTag($attack, 'ROGUE_BLOODROT');
        }
    }
    if ($hero === 'rogue018' || ($hero === 'rogue008' && FaBCRUCount($player, 'ATTACKS') === 2)) {
        FaBWTRTag($attack, 'WTR_POWER:1');
    }
    FaBRoguelikeMonsterAttack($player, $hero, $attack);
    if (in_array($hero, ['rogue003', 'rogue017'], true) && FaBWTRIsAttackAction($attack)) {
        if ($hero === 'rogue017') AddDeck($player, $attack->CardID);
        $deck = &GetDeck($player);
        EngineShuffle($deck);
    }
}

function FaBRoguelikeHit(int $player, string $source, object $attack, int $amount): void {
    $hero = FaBRoguelikeHero($player);
    $state = FaBGetState();
    if ($hero === 'rogue041' && FaBCRUCount($player, 'ATTACKS') === 1
        && ($state['roguelikeEncounter']['scarbitTurn'] ?? -1) !== intval(GetTurnNumber())) {
        $state['roguelikeEncounter']['scarbitTurn'] = intval(GetTurnNumber());
        FaBSetState($state);
        FaBWTRTag($attack, 'GO_AGAIN');
        AddHand($player, 'wounding_blow_blue');
    }
    FaBRoguelikeMonsterHit($player, $hero, $attack);
    if ($hero === 'rogue038' && ($state['roguelikeEncounter']['belcherHitTurn'] ?? -1) !== intval(GetTurnNumber())) {
        $state['roguelikeEncounter']['belcherHitTurn'] = intval(GetTurnNumber());
        FaBSetState($state);
        FaBWTRTag($attack, 'GO_AGAIN');
    }
    $defender = intval($state['defender']);
    if (FaBFaiHeroHit() && $defender !== $player && FaBRoguelikeHero($defender) === 'rogue040'
        && ($state['roguelikeEncounter']['stampedeTurns'] ?? 0) % 2 === 0) {
        $state['roguelikeEncounter']['stampedeInterrupted'] = true;
        FaBSetState($state);
    }
    if ($hero === 'rogue016' && FaBWTRIsAttackAction($attack)) {
        AddDeck($player, 'searing_shot_red');
        $deck = &GetDeck($player);
        array_unshift($deck, array_pop($deck));
        foreach ($deck as $index => $object) $object->mzIndex = $index;
    }
    if ($hero === 'rogue019') {
        $choices = match (FaBWTRBase($attack->CardID)) {
            'soulbead_strike' => ['crane_dance_red', 'crane_dance_yellow', 'crane_dance_blue'],
            'crane_dance' => ['find_center_blue', 'herons_flight_red'],
            default => [],
        };
        if ($choices) AddHand($player, $choices[EngineRandomInt(0, count($choices) - 1)]);
    }
    if (!FaBFaiHeroHit()) return;
    if (in_array('ROGUE_BLOODROT', (array)$attack->TurnEffects, true)) {
        FaBHVYToken(FaBDefaultDefender($player), 'bloodrot_pox', 1, null, null, false, $player);
    }
    if ($hero === 'rogue024') DoDamage($player, $source, intval(FaBGetState()['defender']), 1, 'GENERIC');
    if ($hero === 'rogue028') FaBHVYToken($player, 'spectral_shield', 2);
    if ($hero === 'rogue023' && $amount >= 4) FaBWTRCreateArena($player, 'towering_titan_blue');
    if ($hero === 'rogue029' && FaBWTRIsWeapon($attack)) {
        $weapon = FaBFindUID(intval(FaBObjectCounters($attack)['WEAPON_UID'] ?? 0))['object'] ?? null;
        if ($weapon !== null) FaBSetObjectCounter($weapon, 'POWER', (FaBPowerCounters($weapon) + 1) * ($amount >= 4 ? 2 : 1));
    }
}

function FaBRoguelikeChainLinkResolved(int $player, array $state): void {
    if (FaBRoguelikeHero($player) === 'rogue039' && FaBCRUCount($player, 'ATTACKS') === 1
        && $state['attackPower'] > 0 && $state['defenseValue'] >= $state['attackPower']) {
        FaBSUPCrowd($player, false);
    }
}

function FaBRoguelikeBoo(int $player): void {
    if (FaBRoguelikeHero($player) === 'rogue039' && !FaBSEAHeroCreationBlocked($player)) {
        FaBHVYToken($player, 'vigor', 1, $player, false);
    }
}

function FaBRoguelikeDamage(int $target, int $amount): void {
    if (!FaBSeatIsLive($target)) return;
    switch (FaBRoguelikeHero($target)) {
        case 'rogue034':
            $state = FaBGetState();
            if ($amount >= 4 && empty($state['roguelikeEncounter']['strixScattered'])) {
                $state['roguelikeEncounter']['strixScattered'] = true;
                FaBSetState($state);
                FaBWTRAddEffect($target, 'NO_GO_AGAIN');
                if (function_exists('SetFlashMessage')) SetFlashMessage('The strix scatter and lose go again.');
            }
            break;
        case 'rogue015':
            $colors = ['red', 'yellow', 'blue'];
            for ($i = 0; $i < $amount; ++$i) AddHand($target, 'nimblism_' . $colors[EngineRandomInt(0, 2)]);
            break;
        case 'rogue019':
            for ($i = 0; $i < 4; ++$i) {
                $zen = FaBHVYToken($target, 'zen_state');
                if ($zen !== null) FaBSetObjectCounter($zen, 'BALANCE', 0);
            }
            break;
    }
}


// Local fix: in roguelike matches, a mandatory "choose a hero" prompt for the player whose only
// opposing option is the enemy hero (arcane damage, Runechants, etc.) is answered automatically.
function FaBRoguelikeAutoTarget(): void {
    static $running = false;
    if ($running || empty(FaBGetState()['roguelikeRun'])) return;
    $running = true;
    try {
        for ($guard = 0; $guard < 20; ++$guard) {
            $state = FaBGetState(); $p = 0;
            foreach (FaBLiveSeats() as $seat) if (!isset($state['botProfiles'][$seat]) && !FaBIsPassiveSeat($seat)) { $p = $seat; break; }
            if (!$p) return;
            $dq = new DecisionQueueController(); $d = $dq->NextDecision($p);
            if (!$d || ($d->Type ?? '') !== 'MZCHOOSE') return;
            if (preg_match('/gain|heal|prevent|draw|give|grant|buff|protect|ally/i', (string)($d->Tooltip ?? ''))) return;
            $opponents = [];
            foreach (explode('&', (string)$d->Param) as $ref) {
                $f = FaBIdentityFromMZ($ref);
                if ($f === null) continue;
                if ($f['zone'] !== 'Hero') return;
                if (intval($f['player']) !== $p) $opponents[] = $ref;
            }
            if (count($opponents) !== 1) return;
            if (function_exists('GameValidateDecisionAnswer') && !GameValidateDecisionAnswer($p, $opponents[0])) return;
            $dq->PopDecision($p); $dq->ExecuteStaticMethods($p, $opponents[0]);
        }
    } finally { $running = false; }
}

function FaBRoguelikeMonsterAttack(int $player, string $hero, object $attack): void {
    if (!str_starts_with($hero, 'rogue1')) return;
    $first = FaBCRUCount($player, 'ATTACKS') === 1;
    $defender = FaBDefaultDefender($player);
    $power = intval(CardPower($attack->CardID));
    switch ($hero) {
        case 'rogue150': // Ursur: +2 on the first attack once the defender's graveyard holds 3 or more cards.
            $grave = count(array_filter(GetGraveyard($defender), fn($card) => is_object($card) && empty($card->removed)));
            if ($first && $grave >= 3) FaBWTRTag($attack, 'WTR_POWER:2');
            break;
        case 'rogue151': // Bellona: the first attack each turn has go again.
            if ($first) FaBWTRTag($attack, 'GO_AGAIN');
            break;
        case 'rogue153': // Blasmophet: attacks with 6 or more power have dominate.
            if ($power >= 6) FaBWTRTag($attack, 'DOMINATE');
            break;
        case 'rogue156': // The Jade Tiger: Crouching Tigers get +1 power.
            if (FaBWTRBase($attack->CardID) === 'crouching_tiger') FaBWTRTag($attack, 'WTR_POWER:1');
            break;
        case 'rogue157': // Spectral Miragai: the first attack gets +1 per Spectral Shield, up to 3.
            $shields = min(3, count(FaBChoiceRefs($player, 'Arena', ['base' => 'spectral_shield'])));
            if ($first && $shields) FaBWTRTag($attack, 'WTR_POWER:' . $shields);
            break;
        case 'rogue158': // The Mechropotent: Mechanologist attack actions have go again; the first attack makes the defender discard.
            if (FaBWTRIsAttackAction($attack) && FaBHasType($attack, 'Mechanologist')) FaBWTRTag($attack, 'GO_AGAIN');
            if ($first && FaBHandCount($defender)) FaBDiscardRandom($defender, 1);
            break;
        case 'rogue159': // The Cog Engine: +1 power per cog, up to 3.
            $cogs = min(3, count(FaBChoiceRefs($player, 'Arena', ['type' => 'Cog'])));
            if ($cogs) FaBWTRTag($attack, 'WTR_POWER:' . $cogs);
            break;
        case 'rogue161': // Arakni, Black Widow: the first attack can't be defended by cards from hand.
            if ($first) FaBWTRTag($attack, 'ROGUE_MASK_NOHAND');
            break;
        case 'rogue169': // The Wildwood Titan: +1 power while ahead on life.
            if (intval(GetHealth($player)) > intval(GetHealth($defender))) FaBWTRTag($attack, 'WTR_POWER:1');
            break;
    }
}

function FaBRoguelikeMonsterHit(int $player, string $hero, object $attack): void {
    if (!str_starts_with($hero, 'rogue1')) return;
    $defender = FaBDefaultDefender($player);
    switch ($hero) {
        case 'rogue152': // Nasreth: the defender banishes a random card from hand.
            $hand = FaBChoiceRefs($defender, 'Hand');
            if ($hand) FaBMoveChoice($defender, $hand[EngineRandomInt(0, count($hand) - 1)], 'Hand', 'Banish');
            break;
        case 'rogue154': // Vynserakai: the first hit each turn deals 3 arcane damage.
            $state = FaBGetState();
            if (($state['roguelikeEncounter']['vynserakaiTurn'] ?? -1) !== intval(GetTurnNumber())) {
                $state['roguelikeEncounter']['vynserakaiTurn'] = intval(GetTurnNumber());
                FaBSetState($state);
                FaBARCDealArcane($player, $defender, 3);
            }
            break;
        case 'rogue162': // Arakni, Tarantula: dagger hits make the defender lose 1 life.
            if (FaBHasType($attack, 'Dagger')) FaBARCLoseLife($defender, 1, $player);
            break;
    }
}
