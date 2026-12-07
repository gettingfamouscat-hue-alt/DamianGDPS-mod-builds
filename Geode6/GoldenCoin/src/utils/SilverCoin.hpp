#pragma once
#include "CoinContext.hpp"

namespace SilverCoin {
// Native Item ID is unused by user coins. Reserve two values for this variant,
// so ordinary user coins keep their stock behavior and no new object ID is needed.
inline constexpr int decorative = 9908;
inline constexpr int rewarding = 9909;
inline cocos2d::CCSpriteFrame* silverFrame(cocos2d::CCSpriteFrame* frame) {
    if (!frame) return frame;
    auto* cache = cocos2d::CCSpriteFrameCache::get();
    for (int i = 1; i <= 4; ++i) {
        for (auto prefix : {"secretCoin_b_01_00", "secretCoin_2_b_01_00", "secretCoin_2_01_00"}) {
            auto* candidate = cache->spriteFrameByName(fmt::format("{}{}.png", prefix, i).c_str());
            if (candidate && frame->getTexture() == candidate->getTexture()
                && frame->getRect().equals(candidate->getRect())) {
                auto* silver = cache->spriteFrameByName(fmt::format("secretCoin_2_01_00{}.png", i).c_str());
                return silver ? silver : frame;
            }
        }
    }
    return frame;
}
inline void applyArtwork(cocos2d::CCNode* node) {
    if (auto* sprite = geode::cast::typeinfo_cast<cocos2d::CCSprite*>(node)) {
        auto* original = sprite->displayFrame();
        auto* silver = silverFrame(original);
        if (silver != original) {
            sprite->setUserObject("special-silver-art", cocos2d::CCBool::create(true));
            sprite->setDisplayFrame(silver);
            sprite->setColor(cocos2d::ccWHITE);
        }
    }
    if (auto* children = node->getChildren())
        for (auto* child : geode::cocos::CCArrayExt<cocos2d::CCNode*>(children)) applyArtwork(child);
}
inline int marker(GameObject* object) {
    if (!object || object->m_objectID != 1329) return 0;
    if (auto* saved = geode::cast::typeinfo_cast<cocos2d::CCInteger*>(object->getUserObject("special-silver-marker")))
        return saved->getValue();
    auto* coin = geode::cast::typeinfo_cast<EffectGameObject*>(object);
    return coin && (coin->m_itemID == decorative || coin->m_itemID == rewarding) ? coin->m_itemID : 0;
}
inline bool special(GameObject* object) {
    return marker(object) != 0;
}
inline void apply(GameObject* object) {
    if (!special(object)) return;
    auto* coin = object;
    auto value = marker(coin);
    if (auto* effect = geode::cast::typeinfo_cast<EffectGameObject*>(coin)) effect->m_itemID = value;
    coin->setUserObject("special-silver-marker", cocos2d::CCInteger::create(value));
    coin->m_isNoTouch = !GoldenCoin::isOnGdps() || value != rewarding;
    coin->setObjectColor(cocos2d::ccWHITE);
    coin->setChildColor(cocos2d::ccWHITE);
    if (auto* frame = cocos2d::CCSpriteFrameCache::get()->spriteFrameByName("secretCoin_2_01_001.png"))
        coin->setDisplayFrame(frame);
    applyArtwork(coin);
}
}
