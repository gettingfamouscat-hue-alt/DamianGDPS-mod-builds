#include <Geode/Geode.hpp>
#include <Geode/modify/EditorUI.hpp>
#include <Geode/modify/EffectGameObject.hpp>
#include <Geode/modify/GameObject.hpp>
#include <Geode/modify/GJBaseGameLayer.hpp>
#include <Geode/modify/LevelEditorLayer.hpp>
#include <Geode/modify/SetupObjectOptionsPopup.hpp>
#include <Geode/modify/PlayLayer.hpp>
#include "../utils/SilverCoin.hpp"
using namespace geode::prelude;

class SilverRewardPopup : public Popup {
    EffectGameObject* m_coin = nullptr;
    CCMenuItemToggler* m_reward = nullptr;
    bool init(EffectGameObject* coin) {
        if (!Popup::init(330.f, 180.f)) return false;
        m_coin = coin;
        setTitle("Silver Coin");
        bool owner = GoldenCoin::isOnGdps() && GoldenCoin::accountID() == 1;
        auto* note = CCLabelBMFont::create(owner
            ? "Rewards only on Damian GDPS\nVerified when the owner publishes"
            : "No Touch is locked on\nNo rewards on this server", "chatFont.fnt");
        note->setScale(.65f);
        note->setAlignment(kCCTextAlignmentCenter);
        note->setPosition({165.f, 99.f});
        m_mainLayer->addChild(note);
        if (owner) {
            m_reward = CCMenuItemToggler::createWithStandardSprites(this,
                menu_selector(SilverRewardPopup::onToggle), .65f);
            m_reward->toggle(SilverCoin::marker(coin) == SilverCoin::rewarding);
            m_reward->setPosition({55.f, 59.f});
            m_buttonMenu->addChild(m_reward);
            auto* label = CCLabelBMFont::create("Give 1 user coin", "bigFont.fnt");
            label->setScale(.4f);
            label->setPosition({188.f, 59.f});
            m_mainLayer->addChild(label);
        }
        auto* save = CCMenuItemSpriteExtra::create(ButtonSprite::create("OK"),
            this, menu_selector(SilverRewardPopup::onSave));
        save->setScale(.6f);
        save->setPosition({165.f, 24.f});
        m_buttonMenu->addChild(save);
        return true;
    }
    void onToggle(CCObject*) {}
    void onSave(CCObject*) {
        if (m_reward) m_coin->m_itemID = m_reward->isToggled()
            ? SilverCoin::rewarding : SilverCoin::decorative;
        m_coin->setUserObject("special-silver-marker", CCInteger::create(m_coin->m_itemID));
        SilverCoin::apply(m_coin);
        onClose(nullptr);
    }
public:
    static SilverRewardPopup* create(EffectGameObject* coin) {
        auto* popup = new SilverRewardPopup;
        if (popup->init(coin)) { popup->autorelease(); return popup; }
        delete popup;
        return nullptr;
    }
};

class $modify(SilverEditorUI, EditorUI) {
    static void onModify(auto& self) {
        (void)self.setHookPriorityPost("EditorUI::updateButtons", Priority::Late);
    }
    void onCreateButton(CCObject* sender) {
        auto* node = typeinfo_cast<CCNode*>(sender);
        setUserObject("placing-special-silver"_spr,
            node && node->getUserObject("special-silver-button"_spr) ? CCBool::create(true) : nullptr);
        EditorUI::onCreateButton(sender);
    }
    void onSilverSpecial(CCObject*) {
        if (!SilverCoin::special(m_selectedObject)) return;
        if (auto* coin = typeinfo_cast<EffectGameObject*>(m_selectedObject))
            if (auto* popup = SilverRewardPopup::create(coin)) popup->show();
    }
    void updateButtons() {
        EditorUI::updateButtons();
        if (SilverCoin::special(m_selectedObject) && m_editSpecialBtn) {
            m_editSpecialBtn->setTarget(this, menu_selector(SilverEditorUI::onSilverSpecial));
            m_editSpecialBtn->setVisible(true);
            m_editSpecialBtn->setEnabled(true);
        }
    }
};

class $modify(SilverEditorLayer, LevelEditorLayer) {
    GameObject* createObject(int key, CCPoint position, bool noUndo) {
        auto* object = LevelEditorLayer::createObject(key, position, noUndo);
        if (key == 1329 && m_editorUI && m_editorUI->getUserObject("placing-special-silver"_spr)) {
            if (auto* coin = typeinfo_cast<EffectGameObject*>(object)) {
                coin->m_itemID = SilverCoin::rewarding;
                SilverCoin::apply(coin);
            }
        }
        return object;
    }
};

class $modify(SilverObjectLoad, GameObject) {
    void setObjectColor(ccColor3B const& color) {
        GameObject::setObjectColor(SilverCoin::special(this) ? ccWHITE : color);
    }
    void setChildColor(ccColor3B const& color) {
        GameObject::setChildColor(SilverCoin::special(this) ? ccWHITE : color);
    }
    void updateMainColor(ccColor3B const& color) {
        GameObject::updateMainColor(SilverCoin::special(this) ? ccWHITE : color);
    }
    void updateSecondaryColor(ccColor3B const& color) {
        GameObject::updateSecondaryColor(SilverCoin::special(this) ? ccWHITE : color);
    }
    static GameObject* objectFromVector(std::vector<std::string>& values,
        std::vector<void*>& present, GJBaseGameLayer* layer, bool lowDetail) {
        int marker = values.size() > 80 && (values[80] == "9908" || values[80] == "9909")
            ? (values[80] == "9909" ? SilverCoin::rewarding : SilverCoin::decorative) : 0;
        bool nativeCoin = values.size() > 1 && values[1] == "1329";
        bool collect = nativeCoin && marker == SilverCoin::rewarding && GoldenCoin::isOnGdps();
        std::string noTouch;
        if (collect && values.size() > 121) {
            noTouch = values[121];
            values[121] = "0";
        }
        auto* object = GameObject::objectFromVector(values, present, layer, lowDetail);
        if (collect && values.size() > 121) values[121] = noTouch;
        if (object && object->m_objectID == 1329 && marker) {
            object->setUserObject("special-silver-marker", CCInteger::create(marker));
            if (auto* coin = typeinfo_cast<EffectGameObject*>(object)) coin->m_itemID = marker;
            log::info("Silver variant loaded: marker={}, rewardServer={}, nativeTouch={}",
                marker, GoldenCoin::isOnGdps(), !object->m_isNoTouch);
        }
        SilverCoin::apply(object);
        return object;
    }
};

class $modify(SilverPlayInit, PlayLayer) {
    bool init(GJGameLevel* level, bool noObjects) {
        if (!PlayLayer::init(level, noObjects)) return false;
        if (m_objects) for (auto* object : CCArrayExt<GameObject*>(m_objects)) SilverCoin::apply(object);
        return true;
    }
};

class $modify(SilverEffectObject, EffectGameObject) {
    void customSetup() {
        EffectGameObject::customSetup();
        SilverCoin::apply(this);
    }
    std::string getSaveString(GJBaseGameLayer* layer) {
        if (!SilverCoin::special(this)) return EffectGameObject::getSaveString(layer);
        // Always publish No Touch, even if the current GDPS runtime allows pickup.
        auto previous = m_isNoTouch;
        m_isNoTouch = true;
        auto data = EffectGameObject::getSaveString(layer);
        m_isNoTouch = previous;
        // Native user coins may omit Item ID. A final occurrence persists the
        // variant through saving/copying without inventing an unsupported ID.
        data += fmt::format(",80,{}", SilverCoin::marker(this));
        return data;
    }
};

class $modify(SilverPickupGuard, GJBaseGameLayer) {
    void pickupItem(EffectGameObject* object) {
        if (SilverCoin::special(object)
            && (!GoldenCoin::isOnGdps() || SilverCoin::marker(object) != SilverCoin::rewarding)) return;
        GJBaseGameLayer::pickupItem(object);
    }
};

class $modify(SilverOptionsLock, SetupObjectOptionsPopup) {
    void onClose(CCObject* sender) {
        // The native dialog writes its flags on close. Retain the selected
        // objects through that close, then restore the variant's locked value.
        Ref<GameObject> object = m_gameObject;
        Ref<CCArray> objects = m_gameObjects;
        SetupObjectOptionsPopup::onClose(sender);
        SilverCoin::apply(object);
        if (objects) for (auto* selected : CCArrayExt<GameObject*>(objects)) SilverCoin::apply(selected);
    }
};
