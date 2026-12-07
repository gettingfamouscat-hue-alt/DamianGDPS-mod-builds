#pragma once
#include "CoinContext.hpp"

namespace SilverCoin {
// Native Item ID is unused by user coins. Reserve two values for this variant,
// so ordinary user coins keep their stock behavior and no new object ID is needed.
inline constexpr int decorative = 9908;
inline constexpr int rewarding = 9909;
inline bool special(GameObject* object) {
    auto* coin = geode::cast::typeinfo_cast<EffectGameObject*>(object);
    return coin && coin->m_objectID == 1329
        && (coin->m_itemID == decorative || coin->m_itemID == rewarding);
}
inline void apply(GameObject* object) {
    if (!special(object)) return;
    auto* coin = static_cast<EffectGameObject*>(object);
    coin->m_isNoTouch = !GoldenCoin::isOnGdps() || coin->m_itemID != rewarding;
    if (auto* frame = cocos2d::CCSpriteFrameCache::get()->spriteFrameByName("secretCoin_2_01_001.png"))
        coin->setDisplayFrame(frame);
}
}
