<?php

function FaBRoguelikeLegacyDecks(): array {
    static $data;
    return $data ??= json_decode(file_get_contents(__DIR__ . '/LegacyDecks.json'), true, 64, JSON_THROW_ON_ERROR);
}

function FaBRoguelikeLegacyContent(): array {
    static $data;
    $data ??= json_decode(file_get_contents(__DIR__ . '/LegacyContent.json'), true, 64, JSON_THROW_ON_ERROR);
    if (FaBRoguelikeContentPack1Enabled()) return $data;

    static $base;
    if ($base === null) {
        $base = $data;
        $packHeroes = FaBRoguelikeContentPack1Heroes();
        $packTags = array_map('ucfirst', $packHeroes);
        $base['backgroundTags'] = array_diff($data['backgroundTags'], $packTags);
        foreach ($packHeroes as $hero) {
            unset($base['special']['specialization'][$hero], $base['special']['weapon'][$hero]);
        }
        foreach (['Class', 'Equipment'] as $pool) {
            $base['pools'][$pool] = array_values(array_filter($data['pools'][$pool], fn($row) => !array_intersect($packTags, $row)));
        }
    }
    return $base;
}

function FaBRoguelikeContentPack1Enabled(): bool {
    return getenv('FAB_ROGUELIKE_CONTENT_PACK_1') === '1';
}

function FaBRoguelikeContentPack1Heroes(): array {
    return ['kano', 'dash'];
}

function FaBRoguelikeWorldData(): array {
    static $data;
    return $data ??= json_decode(file_get_contents(__DIR__ . '/World.json'), true, 64, JSON_THROW_ON_ERROR);
}

function FaBRoguelikeGearSlot(string $card): string {
    $types = (array)CardTypes($card);
    if (in_array('Weapon', $types, true)) return in_array('2H', $types, true) ? 'Two hands' : 'Hand';
    foreach (['Head', 'Chest', 'Arms', 'Legs', 'Off-Hand'] as $slot) {
        if (in_array($slot, $types, true)) return $slot;
    }
    return '';
}

function FaBRoguelikeAvailableCards(array $campaign): array {
    $legacy = FaBRoguelikeLegacyContent();
    $cards = ['ironrot_plate'];
    if ($campaign['world'] !== null) $cards[] = 'scabskin_leathers';
    foreach ($legacy['pools'] as $pool) $cards = array_merge($cards, array_column($pool, 0));
    foreach ($legacy['special'] as $pool) foreach ($pool as $entry) {
        $cards = array_merge($cards, (array)$entry);
    }
    foreach ($campaign['heroes'] as $hero) {
        $cards = array_merge($cards, $hero['core'], $hero['rewards'], ...array_column($hero['backgrounds'], 'cards'));
        $cards = array_merge($cards, ...array_column($hero['backgrounds'], 'gear'));
    }
    $cards = array_values(array_unique($cards));
    foreach (FaBRoguelikePitchVariants($cards) as $variants) array_push($cards, ...$variants);
    return array_values(array_unique($cards));
}

function FaBRoguelikePitchVariants(array $cards): array {
    $variants = [];
    foreach ($cards as $card) {
        if (!preg_match('/^(.*)_(red|yellow|blue)$/', $card, $match) || !CardName($card)) continue;
        foreach (['red', 'yellow', 'blue'] as $color) {
            $candidate = $match[1] . '_' . $color;
            if ($candidate !== $card && CardName($candidate) === CardName($card) && CardColor($candidate)) {
                $variants[$card][] = $candidate;
            }
        }
    }
    return $variants;
}

function FaBRoguelikeClientContent(): array {
    $campaign = FaBRoguelikeContent();
    $campaign['legacy'] = FaBRoguelikeLegacyContent();
    $campaign['dialogue'] = json_decode(file_get_contents(__DIR__ . '/Dialogue.json'), true, 64, JSON_THROW_ON_ERROR);
    if ($campaign['world'] !== null) {
        foreach (FaBRoguelikeWorldData()['opponents'] as $id => $opponent) {
            if (isset($opponent['dialogue'])) $campaign['dialogue']['combat'][$id] = $opponent['dialogue'];
        }
    }
    $cards = FaBRoguelikeAvailableCards($campaign);
    $campaign['pitchVariants'] = FaBRoguelikePitchVariants($cards);
    foreach ($cards as $card) {
        if (!CardName($card)) continue;
        $color = CardColor($card);
        $campaign['cardNames'][$card] = CardName($card) . ($color ? ' · ' . $color : '');
        $campaign['prices'][$card] = FaBRoguelikeShopPrice($card);
        $slot = FaBRoguelikeGearSlot($card);
        if ($slot !== '') $campaign['gearSlots'][$card] = $slot;
    }
    foreach ($campaign['legacy']['powers'] as $card => $power) {
        $campaign['cardNames'][$card] = $power['name'];
        $campaign['prices'][$card] = FaBRoguelikeShopPrice($card);
    }
    // Shiyana's campaign: land and mask data, plus what the client needs to apply the gear rule
    // (which faces can use which equipment) and to count majestic cards for influence.
    $campaign['shiyana'] = FaBRoguelikeCampaignData();
    foreach ($campaign['heroes'] as $id => $hero) {
        $campaign['heroTypes'][$id] = FaBRoguelikeClassTypes($hero['hero']);
        // Elements a face plays (its talents and essences), so Aria can offer the elemental monsters it doesn't.
        preg_match_all('/Essence of (\w+)(?: and (\w+))?/', (string)CardFunctional_text_plain($hero['hero']), $essence);
        $campaign['heroElements'][$id] = array_values(array_unique(array_intersect(
            array_merge((array)CardTypes($hero['hero']), $essence[1] ?? [], $essence[2] ?? []), ['Earth', 'Ice', 'Lightning'])));
    }
    foreach ($cards as $card) {
        if (!CardName($card)) continue;
        if (isset($campaign['gearSlots'][$card])) $campaign['gearTypes'][$card] = FaBRoguelikeClassTypes($card);
        elseif (in_array(strtolower((string)CardRarity($card)), ['m', 'majestic', 's', 'super rare', 'l', 'legendary'], true)) {
            $campaign['majestic'][$card] = true;
        }
    }
    return $campaign;
}

function FaBRoguelikeCampaignData(): array {
    static $data;
    return $data ??= json_decode(file_get_contents(__DIR__ . '/Campaign.json'), true, 64, JSON_THROW_ON_ERROR);
}

function FaBRoguelikeClassTypes(string $card): array {
    static $relevant = ['Generic', 'Warrior', 'Guardian', 'Ninja', 'Brute', 'Ranger', 'Runeblade', 'Wizard', 'Illusionist',
        'Mechanologist', 'Assassin', 'Necromancer', 'Merchant', 'Shapeshifter', 'Bard', 'Thief', 'Pirate', 'Adjudicator',
        'Light', 'Shadow', 'Elemental', 'Earth', 'Ice', 'Lightning', 'Draconic', 'Mystic', 'Royal', 'Chaos', 'Revered', 'Reviled'];
    return array_values(array_intersect((array)CardTypes($card), $relevant));
}

function FaBRoguelikeContent(): array {
    $source = FaBRoguelikeLegacyDecks();
    $packEnabled = FaBRoguelikeContentPack1Enabled();
    $backgrounds = json_decode(file_get_contents(__DIR__ . '/Backgrounds.json'), true, 64, JSON_THROW_ON_ERROR);
    $rewardPools = [
        'fai' => ['ancestral_empowerment_red', 'blaze_headlong_red', 'lava_vein_loyalty_blue', 'lava_vein_loyalty_red',
            'phoenix_form_red', 'rise_from_the_ashes_red', 'scar_for_a_scar_red', 'snatch_red',
            'brand_with_cinderclaw_red', 'inflame_red', 'flamecall_awakening_red', 'flameborn_retribution_red', 'stoke_the_flames_red', 'trade_in_red', 'flex_red', 'wounding_blow_blue'],
        'arakni' => ['cut_to_the_chase_red', 'infect_blue', 'infiltrate_red', 'leave_no_witnesses_red',
            'looking_for_a_scrap_red', 'razors_edge_red', 'sink_below_red', 'spike_with_bloodrot_red',
            'prowl_red', 'sedate_red', 'virulent_touch_red', 'wither_red', 'infect_yellow', 'prowl_yellow', 'sedate_blue', 'wither_blue'],
        'bravo' => ['cartilage_crush_red', 'chokeslam_blue', 'crippling_crush_red', 'debilitate_blue',
            'emerging_power_blue', 'pummel_red', 'spinal_crush_red', 'staunch_response_yellow',
            'cartilage_crush_yellow', 'crush_confidence_yellow', 'debilitate_yellow', 'disable_blue', 'emerging_dominance_blue', 'thunder_quake_blue', 'staunch_response_blue', 'rally_the_rearguard_blue'],
        'dorinthea' => ['biting_blade_blue', 'blade_runner_red', 'glint_the_quicksilver_blue', 'hit_and_run_blue',
            'ironsong_response_red', 'out_for_blood_red', 'rout_red', 'slice_and_dice_red',
            'hit_and_run_yellow', 'stroke_of_foresight_red', 'ironsong_response_yellow', 'in_the_swing_blue', 'ironsong_response_blue', 'out_for_blood_blue', 'overpower_blue', 'stroke_of_foresight_blue'],
        'lexi' => ['boltn_shot_red', 'buzz_bolt_yellow', 'chilling_icevein_blue', 'dazzling_crescendo_red',
            'electrify_blue', 'lightning_press_red', 'read_the_glide_path_red', 'searing_shot_red',
            'frazzle_yellow', 'blizzard_bolt_red', 'chilling_icevein_yellow', 'entwine_lightning_red', 'over_flex_red', 'take_aim_red', 'pitfall_trap_yellow', 'heavens_claws_red'],
        'kano' => ['aether_flare_red', 'aether_spindle_red', 'aether_wildfire_red', 'blazing_aether_red',
            'emeritus_scolding_blue', 'lesson_in_lava_yellow', 'sonic_boom_yellow', 'zap_blue',
            'zap_red', 'scalding_rain_yellow', 'voltic_bolt_yellow', 'zap_yellow', 'pry_blue', 'reverberate_blue', 'scalding_rain_blue', 'timekeepers_whim_blue'],
        'dash' => ['boom_grenade_red', 'hyper_driver_red', 'induction_chamber_red', 'maximum_velocity_red',
            'spark_of_genius_yellow', 't_bone_red', 'teklo_core_blue', 'zero_to_sixty_red',
            'rotary_ram_red', 'throttle_red', 'zipper_hit_red', 'over_loop_yellow', 'throttle_yellow', 'zipper_hit_yellow', 'payload_blue', 'throttle_blue'],
        'viserai' => ['mauvrion_skies_red', 'reduce_to_runechant_red', 'condemn_to_slaughter_red', 'runeblood_incantation_red', 'malefic_incantation_red', 'spellblade_assault_red', 'mordred_tide_red', 'sonata_arcanix_red',
            'rune_flash_red', 'shrill_of_skullform_red', 'meat_and_greet_yellow', 'shrill_of_skullform_yellow', 'spellblade_assault_yellow', 'mauvrion_skies_blue', 'meat_and_greet_blue', 'shrill_of_skullform_blue'],
        'aurora' => ['arc_lightning_yellow', 'flowing_stormstrike_red', 'mercurial_skies_red', 'stinging_sprite_red', 'electryn_mindmeld_yellow', 'burn_up_shock_red', 'tempestuous_kiss_red', 'vaporize_shock_yellow',
            'hit_the_high_notes_red', 'lightning_form_red', 'lightning_surge_red', 'meat_and_greet_red', 'runerager_swarm_red', 'second_strike_red', 'hit_the_high_notes_yellow', 'hocus_pocus_blue'],
        'vynnset' => ['oblivion_blue', 'deathly_delight_red', 'seeping_shadows_red', 'vexing_gloomblade_red', 'envelop_in_darkness_red', 'unhallowed_rites_red', 'sinspeaker_gloomblade_red', 'funeral_moon_red'],
        'kassai' => ['blood_on_her_hands_yellow', 'raise_an_army_yellow', 'blade_flurry_red', 'twinning_blade_yellow', 'swordmasters_shine_red', 'glint_the_quicksilver_blue', 'out_for_blood_yellow', 'slice_and_dice_red',
            'draw_swords_yellow', 'engaged_swiftblade_yellow', 'lead_with_speed_yellow', 'goblet_of_bloodrun_wine_blue', 'agile_engagement_red', 'cut_the_deck_red', 'take_it_on_the_chin_red', 'vigorous_engagement_red'],
        'olympia' => ['up_the_ante_blue', 'visit_the_golden_anvil_blue', 'commanding_performance_red', 'fatal_engagement_yellow', 'escalate_bloodshed_red', 'cut_the_deck_red', 'spoils_of_war_red', 'toe_the_line_red',
            'rising_energy_red', 'rising_speed_red', 'wage_agility_red', 'wage_vigor_red', 'edge_ahead_yellow', 'lead_with_speed_yellow', 'hold_em_blue', 'wage_agility_blue'],
        'fang' => ['hunts_end_red', 'fresh_from_the_forge_red', 'long_whisker_loyalty_red', 'affirm_loyalty_red', 'fire_and_brimstone_red', 'endear_devotion_red', 'searing_gaze_red', 'stabbing_pain_red',
            'for_the_dracai_red', 'sworn_vengeance_red', 'sworn_vengeance_yellow', 'point_of_engagement_blue', 'sworn_vengeance_blue', 'twist_and_turn_blue', 'incision_red', 'pledge_fealty_red'],
        'boltyn' => ['lumina_ascension_yellow', 'v_of_the_vanguard_yellow', 'bolting_blade_yellow', 'spirit_of_war_red', 'banneret_of_courage_yellow', 'bravery_of_the_blade_red', 'battlefield_beacon_yellow', 'beckoning_light_red',
            'express_lightning_red', 'take_flight_red', 'cross_the_line_yellow', 'express_lightning_yellow', 'take_flight_yellow', 'courageous_steelhand_red', 'courageous_steelhand_yellow', 'battlefield_blitz_red'],
        'prism' => ['arc_light_sentinel_yellow', 'herald_of_judgment_yellow', 'herald_of_erudition_yellow', 'herald_of_sekem_red', 'herald_of_victoria_yellow', 'merciful_retribution_yellow', 'war_cry_of_themis_yellow', 'herald_of_triumph_red',
            'herald_of_tenacity_red', 'wartune_herald_red', 'herald_of_rebirth_blue', 'herald_of_tenacity_blue', 'wartune_herald_blue', 'ode_to_wrath_yellow', 'illuminate_red', 'seek_enlightenment_red'],
        'kayo' => ['ready_to_roll_blue', 'reckless_charge_blue', 'massacre_red', 'beast_within_yellow', 'bam_bam_yellow', 'feral_instinct_yellow', 'challenge_the_alpha_yellow', 'reckless_stampede_red',
            'rising_power_red', 'run_into_trouble_red', 'wild_ride_red', 'agile_windup_yellow', 'bare_fangs_yellow', 'pack_call_yellow', 'rising_power_yellow', 'wild_ride_yellow'],
        'betsy' => ['bet_big_red', 'drink_em_under_the_table_red', 'pec_perfect_red', 'clash_of_bravado_yellow', 'trounce_red', 'debilitate_red', 'chokeslam_red', 'thunder_quake_red',
            'over_the_top_red', 'smack_of_reality_red', 'wage_might_red', 'wage_vigor_red', 'command_respect_blue', 'concuss_blue', 'over_the_top_blue', 'pint_of_strong_and_stout_blue'],
        'victor_goldmane' => ['the_golden_son_yellow', 'visit_goldmane_estate_blue', 'clash_of_bravado_yellow', 'clash_of_heads_yellow', 'clash_of_chests_yellow', 'imperial_ledger_red', 'fools_gold_yellow', 'pec_perfect_red',
            'thunk_red', 'mighty_windup_yellow', 'thunk_yellow', 'wallop_yellow', 'command_respect_blue', 'concuss_blue', 'mighty_windup_blue', 'thunk_blue'],
        'uzuri' => ['shake_down_red', 'double_trouble_red', 'shred_red', 'kiss_of_death_red', 'art_of_desire_body_red', 'undercover_acquisition_red', 'bite_red', 'spike_with_frailty_red',
            'sneak_attack_red', 'infect_yellow', 'isolate_yellow', 'sedate_yellow', 'wither_yellow', 'prowl_blue', 'sedate_blue', 'wither_blue'],
        'azalea' => ['red_in_the_ledger_red', 'judge_jury_executioner_red', 'nock_the_deathwhistle_blue', 'remorseless_red', 'endless_arrow_red', 'three_of_a_kind_red', 'monkey_powder_red', 'silver_the_tip_red',
            'salvage_shot_red', 'sedation_shot_red', 'skybound_shot_red', 'spire_sniping_red', 'widowmaker_red', 'withering_shot_red', 'sedation_shot_yellow', 'spire_sniping_yellow'],
        'riptide' => ['murky_water_red', 'take_the_bait_red', 'buzzsaw_trap_blue', 'collapsing_trap_blue', 'spike_pit_trap_blue', 'intoxicating_shot_blue', 'tiger_trap_red', 'barbed_undertow_red',
            'sedation_shot_red', 'withering_shot_red', 'falcon_wing_yellow', 'infecting_shot_yellow', 'murkmire_grapnel_yellow', 'bloodrot_trap_red', 'frailty_trap_red', 'inertia_trap_red'],
        'maxx_nitro' => ['high_octane_red', 'maximum_velocity_red', 'bios_update_red', 'heist_red', 'ghost_protocol_architect_red', 'big_shot_red', 'bull_bar_red', 'hit_the_gas_blue',
            'jump_start_red', 'sprocket_rocket_red', 't_bone_red', 'twintek_charging_station_red', 'zero_to_fifty_red', 'zero_to_sixty_red', 'zipper_hit_red', 'crankshaft_yellow'],
        'data_doll_mkii' => ['micro_processor_blue', 'plasma_mainline_red', 'quantum_processor_yellow', 'prismatic_lens_yellow', 'null_time_zone_blue', 'grinding_gears_blue', 'clamp_press_blue', 'heist_red'],
        'teklovossen' => ['high_octane_red', 'dissolution_sphere_yellow', 'quantum_processor_yellow', 'convection_amplifier_red', 'signal_jammer_blue', 'heavy_metal_hardcore_red', 'bios_update_red', 'heist_red'],
        'enigma' => ['moon_chakra_blue', 'three_visits_red', 'wax_and_wane_blue', 'manifestation_of_miragai_blue', 'sacred_art_immortal_lunar_shrine_blue', 'fractal_creation_blue', 'phantasmal_symbiosis_yellow', 'miraging_metamorph_red',
            'spectral_manifestations_red', 'astral_etchings_blue', 'first_tenet_of_chi_moon_blue', 'inner_chi_blue', 'second_tenet_of_chi_tide_blue', 'single_minded_determination_blue', 'solitary_companion_blue', 'spillover_blue'],
        'zen' => ['shapeless_form_blue', 'tooth_and_claw_red', 'sacred_art_jade_tiger_domain_blue', 'shifting_winds_of_the_mystic_beast_blue', 'wind_chakra_blue', 'bonds_of_ancestry_yellow', 'crane_dance_yellow', 'recoil_blue',
            'tiger_form_incantation_yellow', 'biting_breeze_red', 'flex_claws_red', 'pouncing_qi_red', 'qi_unleashed_red', 'untamed_red', 'biting_breeze_yellow', 'aspect_of_tiger_mind_blue'],
        'nuu' => ['serpents_kiss_blue', 'sacred_art_undercurrent_desires_blue', 'tide_chakra_blue', 'sirens_call_red', 'back_stab_blue', 'bite_blue', 'whittle_from_bone_blue', 'plunder_the_poor_yellow',
            'bonds_of_memory_red', 'desires_of_flesh_red', 'double_trouble_red', 'impulsive_desire_red', 'minds_desire_red', 'bonds_of_attraction_blue', 'bonds_of_memory_blue', 'deep_blue_sea_blue'],
        'katsu' => ['lord_of_wind_blue', 'mugenshi_release_yellow', 'retrace_the_past_blue', 'visit_the_floating_dojo_blue', 'bonds_of_ancestry_red', 'blackout_kick_yellow', 'spinning_wheel_kick_yellow', 'rushing_river_yellow',
            'head_jab_red', 'open_the_center_red', 'whelming_gustwave_red', 'be_like_water_yellow', 'descendent_gustwave_yellow', 'head_jab_yellow', 'one_two_punch_yellow', 'one_two_punch_blue'],
        'benji' => ['spring_tidings_yellow', 'wander_with_purpose_yellow', 'spinning_wheel_kick_blue', 'dragon_power_red', 'spinning_wheel_kick_red', 'recoil_blue', 'blackout_kick_red', 'bonds_of_ancestry_yellow',
            'back_heel_kick_yellow', 'be_like_water_yellow', 'head_jab_yellow', 'one_two_punch_yellow', 'plunge_yellow', 'salt_the_wound_yellow', 'twin_twisters_yellow', 'one_two_punch_blue'],
        'oscilio' => ['sigil_of_brilliance_yellow', 'core_reaction_yellow', 'flash_bolt_blue', 'null_shock_yellow', 'core_reaction_blue', 'astral_bridge_red', 'arc_ramp_blue', 'consign_to_cosmos_shock_yellow',
            'glyph_overlay_red', 'photon_splicing_red', 'trailblazing_aether_red', 'etchings_of_arcana_yellow', 'comet_storm_shock_red', 'sigil_of_forethought_blue', 'blast_to_oblivion_red', 'flash_red'],
        'verdance' => ['heartbeat_of_candlehold_blue', 'ring_of_roses_yellow', 'rampant_growth_life_yellow', 'light_up_the_leaves_red', 'glyph_overlay_blue', 'cindering_foresight_blue', 'dampen_yellow', 'aether_spindle_blue',
            'blossoming_decay_red', 'fruits_of_the_forest_red', 'fyendals_fighting_spirit_red', 'harvest_season_red', 'blossoming_decay_yellow', 'autumns_touch_blue', 'blossoming_decay_blue', 'fruits_of_the_forest_blue'],
        'florian' => ['germinate_blue', 'explosive_growth_blue', 'thistle_bloom_life_yellow', 'splintering_deadwood_red', 'runic_reclamation_red', 'snuff_out_red', 'vantage_point_red', 'splintering_deadwood_yellow',
            'runerager_swarm_red', 'arcane_cussing_yellow', 'splintering_deadwood_blue', 'arcane_seeds_life_red', 'cadaverous_tilling_red', 'fruits_of_the_forest_red', 'strong_yield_red', 'autumns_touch_blue'],
        'briar' => ['anthem_of_spring_blue', 'force_of_nature_blue', 'stinging_sprite_yellow', 'electryn_mindmeld_yellow', 'rites_of_lightning_red', 'explosive_growth_red', 'rites_of_lightning_blue', 'stinging_sprite_blue',
            'stir_the_wildwood_yellow', 'entwine_earth_red', 'entwine_lightning_red', 'burgeoning_red', 'evergreen_red', 'earthlore_surge_red', 'sow_tomorrow_red', 'weave_earth_red'],
        'oldhim' => ['endless_winter_red', 'northern_winds_blue', 'oaken_old_red', 'biting_gale_blue', 'monolith_of_galcia_blue', 'turn_timber_blue', 'awakening_blue', 'biting_gale_red',
            'entangle_blue', 'mulch_blue', 'strength_of_sequoia_blue', 'turn_timber_red', 'thump_red', 'thump_blue', 'embolden_red', 'frost_fang_red'],
        'iyslander' => ['frost_hex_blue', 'ice_eternal_blue', 'sigil_of_permafrost_yellow', 'succumb_to_winter_blue', 'sigil_of_permafrost_red', 'succumb_to_winter_red', 'voltic_veil_red', 'encase_red',
            'brain_freeze_blue', 'aether_hail_blue', 'arcane_twining_blue', 'emeritus_scolding_blue', 'frosting_blue', 'ice_bolt_blue', 'photon_splicing_blue', 'pyroglyphic_protection_blue'],
        'chane' => ['eclipse_blue', 'soul_reaping_red', 'deathly_delight_red', 'unhallowed_rites_red', 'unhallowed_rites_yellow', 'unhallowed_rites_blue', 'deathly_wail_blue', 'vexing_gloomblade_blue',
            'rifted_torment_red', 'rip_through_reality_red', 'seeds_of_agony_red', 'seeds_of_agony_yellow', 'rifted_torment_blue', 'seeping_shadows_yellow', 'consuming_volition_red', 'ghostly_visit_red'],
        'levia' => ['doomsday_blue', 'soul_harvest_blue', 'wall_breaker_blue', 'ram_raider_blue', 'consuming_lash_yellow', 'hellbound_assault_blue', 'endless_maw_yellow', 'endless_maw_blue',
            'hungering_slaughterbeast_red', 'unworldly_bellow_red', 'hungering_slaughterbeast_yellow', 'deadwood_rumbler_blue', 'dread_screamer_blue', 'unworldly_bellow_blue', 'endless_maw_red', 'writhing_beast_hulk_red'],
    ];
    $heroes = [];
    foreach ($source['starters'] as $id => [$hero, $cards]) {
        if (!$packEnabled && in_array($id, FaBRoguelikeContentPack1Heroes(), true)) continue;
        $heroBackgrounds = [];
        foreach ($backgrounds[$id] as $key => [$name, $gear, $extra]) {
            $heroBackgrounds[$key] = ['name' => $name, 'gear' => $gear, 'cards' => $extra];
        }
        $heroes[$id] = ['name' => FaBRoguelikeHeroName($id, $hero), 'hero' => $hero, 'startHealth' => (int)CardHealth($hero), 'core' => $cards,
            'backgrounds' => $heroBackgrounds, 'rewards' => $rewardPools[$id]];
    }
    $routes = [
        ['rogue020' => 'Take the village road', 'rogue014' => 'Slip through the back lanes', 'rogue027' => 'Catch a ferry'],
        ['rogue016' => 'Take the long way around', 'rogue021' => 'Approach the roadblock', 'rogue003' => 'Slip into the forest'],
        ['rogue022' => 'Stop for the night', 'rogue018' => 'Leave town immediately'],
        ['rogue024' => 'Cross the river here', 'rogue029' => 'Look for a bridge downstream', 'rogue028' => 'Head upstream to town'],
        ['rogue023' => 'Take the high pass', 'rogue030' => 'Travel through the ravine', 'rogue031' => 'Enter the cavern'],
        ['rogue017' => 'Cross under cover of darkness', 'rogue015' => 'Find a different way across', 'rogue019' => 'Brave the bridge'],
        ['rogue008' => 'Approach your destination'],
    ];
    $encounters = [];
    foreach ($source['encounters'] as $id => [$name, $health]) $encounters[$id] = ['name' => $name, 'health' => $health];
    $rounds = FaBRoguelikeRounds($routes, $encounters);
    $cave = ['name' => $source['encounters']['rogue025'][0], 'health' => $source['encounters']['rogue025'][1],
        'route' => 'Explore the cave'];
    $linked = ['rogue025' => true];
    foreach ($rounds as $row) $linked += $row;
    $archive = array_diff_key($encounters, $linked);
    $world = null;
    if ($packEnabled) {
        $world = FaBRoguelikeWorldData();
        foreach ($world['opponents'] as $id => $opponent) {
            $encounters[$id] = ['name' => $opponent['name'], 'health' => $opponent['health']];
        }
        foreach ($world['regions'] as &$region) {
            if (!isset($region['act'])) continue;
            $act = &$region['act'];
            $act['rounds'] = FaBRoguelikeRounds($act['rounds'], $encounters);
            if (isset($act['detours'])) $act['detours'] = FaBRoguelikeRounds($act['detours'], $encounters);
            if (isset($act['legacyRounds'])) {
                $legacy = $act;
                $legacy['title'] = 'Act II · ' . $region['name'];
                foreach (['rounds', 'story', 'travel'] as $key) {
                    $legacy[$key] = array_map(fn($round) => $act[$key][$round], $act['legacyRounds']);
                }
                $hunts = array_replace(...array_values($act['detours']));
                $legacy['retiredBosses'] = ['rhinar' => $hunts['rhinar']];
                unset($hunts['rhinar']);
                $legacy['detours'] = [count($legacy['rounds']) - 1 => $hunts];
                unset($legacy['legacyRounds'], $act['legacyRounds']);
                $region['legacyAct'] = $legacy;
            }
            unset($act);
        }
        unset($region, $world['opponents']);
    }
    return ['heroes' => $heroes, 'rounds' => $rounds,
        'marketRounds' => [3, 6], 'cave' => ['round' => 3, 'id' => 'rogue025', 'enemy' => $cave],
        'archive' => $archive, 'world' => $world];
}

function FaBRoguelikeRounds(array $routes, array $encounters): array {
    $rounds = [];
    foreach ($routes as $round => $choices) {
        foreach ($choices as $id => $choice) {
            $rounds[$round][$id] = (is_string($choice) ? ['route' => $choice] : $choice) + $encounters[$id];
        }
    }
    return $rounds;
}

function FaBRoguelikeDeck(string $hero, array $gear, array $cards): array {
    $weapons = [];
    $equipment = [];
    foreach ($gear as $card) {
        $types = (array)CardTypes($card);
        if (in_array('Weapon', $types, true)) $weapons[] = $card;
        elseif (in_array('Equipment', $types, true)) $equipment[] = $card;
        else throw new RuntimeException('Unknown encounter equipment ' . $card);
    }
    foreach (array_merge([$hero], $cards) as $card) {
        if (CardName($card) === null) throw new RuntimeException('Unknown encounter card ' . $card);
    }
    return ['success' => true, 'hero' => $hero, 'weapons' => $weapons, 'equipment' => $equipment, 'mainDeck' => $cards];
}

function FaBRoguelikeEncounter(array $input): array {
    $content = FaBRoguelikeContent();
    $hero = $content['heroes'][$input['hero']] ?? null;
    $background = $hero['backgrounds'][$input['background']] ?? null;
    $cave = $content['cave'];
    $act = $input['act'] ?? null;
    $enemy = $input['opponent'];
    $round = $input['round'];
    if ($act !== null) {
        if ($content['world'] === null) throw new InvalidArgumentException('Content Pack 1 is not enabled.');
        $region = $content['world']['regions'][$act] ?? [];
        $actContent = ($input['campaign'] ?? null) === $act
            ? ($region['act'] ?? null) : ($region['legacyAct'] ?? $region['act'] ?? null);
        $opponent = $actContent['rounds'][$round][$enemy] ?? $actContent['detours'][$round][$enemy] ?? null;
        if ($actContent !== null && $round === count($actContent['rounds']) - 1) {
            $opponent ??= $actContent['retiredBosses'][$enemy] ?? null;
        }
        if (!isset($input['deck'], $input['gear'], $input['powers'])) throw new InvalidArgumentException('Missing run loadout.');
    } else {
        $opponent = $round === $cave['round'] && $enemy === $cave['id'] ? $cave['enemy']
            : ($content['rounds'][$round][$enemy] ?? null);
        if ($round === 0 && $opponent === null) $opponent = $content['archive'][$enemy] ?? null;
    }
    // Shiyana's campaign: a land's own final boss (Chane ends Solana), harder enemies in later lands, and masks.
    $shiyana = ($input['shiyana'] ?? false) === true;
    $campaignData = FaBRoguelikeCampaignData();
    $boss = null;
    if ($shiyana && $act === null && $round === count($content['rounds']) - 1) {
        $boss = $campaignData['bosses'][$enemy] ?? null;
        if ($boss !== null) $opponent = $boss;
    }
    // Monster fights the campaign adds to Solana's classic route.
    if ($shiyana && $act === null && $boss === null && isset($campaignData['lands']['solana_frontier']['monsters'][(string)$round][$enemy])) {
        $boss = FaBRoguelikeWorldData()['opponents'][$enemy] ?? null;
        if ($boss !== null) $opponent = $boss;
    }
    $scale = $shiyana ? intval($input['scale'] ?? 0) : 0;
    if ($scale < 0 || $scale > 3) throw new InvalidArgumentException('Invalid campaign scale.');
    $masks = $shiyana ? ($input['masks'] ?? []) : [];
    if (!is_array($masks) || !array_is_list($masks) || count($masks) > 8) throw new InvalidArgumentException('Invalid masks.');
    foreach ($masks as $mask) {
        if (!is_string($mask) || !isset($campaignData['masks'][$mask])) throw new InvalidArgumentException('Invalid mask.');
    }
    if ($hero === null || $background === null || $opponent === null) {
        throw new InvalidArgumentException('Invalid encounter setup.');
    }
    $gear = array_merge($background['gear'], ['ironrot_plate']);
    $powers = [];
    if (isset($input['deck'], $input['gear'])) {
        $deck = $input['deck'];
        $gear = $input['gear'];
        $powers = $input['powers'];
        $available = array_fill_keys(FaBRoguelikeAvailableCards($content), true);
        if (count($deck) > 2048 || count($gear) > 6 || count($powers) > 40) throw new InvalidArgumentException('Too many run cards.');
        foreach ($deck as $card) {
            if (!isset($available[$card]) || !CardName($card) || array_intersect(['Hero', 'Weapon', 'Equipment'], (array)CardTypes($card))) {
                throw new InvalidArgumentException('Invalid run deck card.');
            }
        }
        $slots = [];
        $hands = 0;
        foreach ($gear as $card) {
            $slot = FaBRoguelikeGearSlot($card);
            if (!isset($available[$card]) || $slot === '' || (isset($slots[$slot]) && $slot !== 'Hand')) {
                throw new InvalidArgumentException('Invalid run equipment.');
            }
            $slots[$slot] = true;
            $hands += match ($slot) {'Two hands' => 2, 'Hand', 'Off-Hand' => 1, default => 0};
        }
        if ($hands > 2) throw new InvalidArgumentException('Your weapons and off-hand use more than two hands.');
        $powerCatalog = FaBRoguelikeLegacyContent()['powers'];
        foreach ($powers as $power) if (!isset($powerCatalog[$power])) throw new InvalidArgumentException('Invalid run power.');
    } else {
        $deck = FaBRoguelikePreviousDeck($input, $hero, $background, $content['marketRounds']);
    }
    if ($input['health'] < 1 || $input['health'] > 99) throw new InvalidArgumentException('Invalid starting health.');

    $regionalOpponent = $boss ?? ($act !== null ? (FaBRoguelikeWorldData()['opponents'][$enemy] ?? null) : null);
    if ($regionalOpponent !== null) {
        $enemyGear = $regionalOpponent['gear'];
        $enemyCards = [];
        foreach ($regionalOpponent['cards'] as $card => $count) {
            array_push($enemyCards, ...array_fill(0, $count, $card));
        }
    } else {
        [, , , , $enemyGear, $enemyCards] = FaBRoguelikeLegacyDecks()['encounters'][$enemy];
    }
    return [
        'runId' => $input['runId'],
        'act' => $act,
        'washedScent' => $act === 'savage_lands' && $enemy === 'rogue004' && ($input['washedScent'] ?? false) === true,
        'powers' => $powers,
        'botProfile' => match ($enemy) {
            'rogue008', 'rogue015', 'rogue017', 'rogue019' => 'ira',
            'rogue016', 'rogue024', 'rogue043' => 'lexi',
            'rogue014' => 'arakni',
            default => 'roguelike',
        },
        'opponentDeck' => FaBRoguelikeDeck($enemy, $enemyGear, $enemyCards),
        'health' => [1 => $input['health'], 2 => $opponent['health'] + $scale * intval($campaignData['scaling']['healthPerLand'] ?? 0)],
        'masks' => array_values(array_unique($masks)),
        'deck' => FaBRoguelikeDeck($hero['hero'], $gear, $deck),
    ];
}

function FaBRoguelikePreviousDeck(array $input, array $hero, array $background, array $marketRounds): array {
    $rewards = $input['rewards'];
    if (count($rewards) !== $input['round']) throw new InvalidArgumentException('Invalid encounter setup.');
    $deck = array_merge($hero['core'], $background['cards']);
    $marketVisits = count(array_filter($marketRounds, fn($round) => $round <= $input['round']));
    if (count($input['removed']) > 6 * $marketVisits || count($input['purchases']) > 4 * $marketVisits) {
        throw new InvalidArgumentException('Invalid market choices.');
    }
    foreach (array_merge($rewards, $input['purchases']) as $reward) {
        if ($reward === 'skip') continue;
        if (!in_array($reward, $hero['rewards'], true)) throw new InvalidArgumentException('Invalid card reward.');
        $deck[] = $reward;
    }
    foreach ($input['removed'] as $card) {
        $index = array_search($card, $deck, true);
        if ($index === false) throw new InvalidArgumentException('Cannot remove a card that is missing from your deck.');
        unset($deck[$index]);
    }
    return array_values($deck);
}

function FaBRoguelikeShopPrice(string $card): int {
    $power = FaBRoguelikeLegacyContent()['powers'][$card] ?? null;
    if ($power !== null) return ['Common' => 6, 'Rare' => 8, 'Majestic' => 10][$power['rarity']];
    if (FaBRoguelikeGearSlot($card) !== '') return in_array(strtolower((string)CardRarity($card)), ['l', 'legendary'], true) ? 12 : 4;
    return match (strtolower((string)CardRarity($card))) {
        'rare', 'r' => 4,
        'super rare', 's', 'majestic', 'm' => 6,
        default => 2,
    };
}

// A face's display name: the hero card's own name when it matches the face (Data Doll MKII), otherwise the face's id.
function FaBRoguelikeHeroName(string $id, string $hero): string {
    $name = (string)CardName($hero);
    $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $name));
    return trim($slug, '_') === $id ? $name : ucwords(str_replace('_', ' ', $id));
}
