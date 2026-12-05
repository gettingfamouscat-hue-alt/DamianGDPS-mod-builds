#include <Geode/Geode.hpp>
#include <Geode/modify/LevelBrowserLayer.hpp>
#include <Geode/ui/TextInput.hpp>
#include <functional>

using namespace geode::prelude;

namespace {
bool recentLevels(GJSearchObject* object) {
    return object && object->m_searchType == SearchType::Recent && object->isLevelSearchObject();
}
std::string fold(std::string text) {
    for (auto& c : text) if (c >= 'A' && c <= 'Z') c += 'a' - 'A';
    return text;
}
std::string clean(std::string text) {
    auto first = text.find_first_not_of(" \t\r\n");
    if (first == std::string::npos) return {};
    return text.substr(first, text.find_last_not_of(" \t\r\n") - first + 1);
}

class NameFilterPopup : public Popup {
    TextInput* m_input = nullptr;
    std::function<void(std::string)> m_apply;
    bool init(std::string const& query, std::function<void(std::string)> apply) {
        if (!Popup::init(360.f, 200.f)) return false;
        setTitle("Recent name filter");
        m_apply = std::move(apply);
        auto text = CCLabelBMFont::create("Match text anywhere in the level name", "chatFont.fnt");
        text->setScale(.65f); text->setPosition({180.f, 151.f}); m_mainLayer->addChild(text);
        m_input = TextInput::create(280.f, "Part of a level name");
        m_input->setCommonFilter(CommonFilter::Any);
        m_input->setMaxCharCount(40); m_input->setString(query);
        m_input->setPosition({180.f, 113.f}); m_mainLayer->addChild(m_input);
        auto note = CCLabelBMFont::create("Checks up to 20 Recent pages at a time", "chatFont.fnt");
        note->setScale(.6f); note->setPosition({180.f, 78.f}); m_mainLayer->addChild(note);
        auto add = [&](char const* caption, float x, SEL_MenuHandler handler) {
            auto sprite = ButtonSprite::create(caption); sprite->setScale(.65f);
            auto button = CCMenuItemSpriteExtra::create(sprite, this, handler);
            button->setPosition({x, 35.f}); m_buttonMenu->addChild(button);
        };
        add("Clear", 104.f, menu_selector(NameFilterPopup::onClear));
        add("Apply", 256.f, menu_selector(NameFilterPopup::onApply));
        return true;
    }
    void submit(std::string value) {
        auto apply = m_apply;
        onClose(nullptr);
        apply(std::move(value));
    }
    void onApply(CCObject*) { submit(clean(m_input->getString())); }
    void onClear(CCObject*) { submit({}); }
public:
    static NameFilterPopup* create(std::string const& query, std::function<void(std::string)> apply) {
        auto ret = new NameFilterPopup;
        if (ret->init(query, std::move(apply))) { ret->autorelease(); return ret; }
        delete ret; return nullptr;
    }
};
}

class $modify(RecentNameBrowser, LevelBrowserLayer) {
    struct Fields {
        std::string query;
        int remaining = 20;
        int direction = 1;
        bool scanning = false;
        bool exited = false;
        Ref<GJSearchObject> pending;
        Ref<CCMenuItemSpriteExtra> stop;
    };

    bool filtered() {
        return recentLevels(m_searchObject) && !m_fields->query.empty();
    }
    void showStop() { if (m_fields->stop) m_fields->stop->setVisible(m_fields->scanning); }
    void stopScan() {
        unschedule(schedule_selector(RecentNameBrowser::scanNext));
        m_fields->pending = nullptr;
        m_fields->scanning = false;
        showStop();
    }
    void applyFilter(std::string query) {
        if (m_fields->exited || !recentLevels(m_searchObject)) return;
        stopScan(); m_fields->query = std::move(query); m_fields->direction = 1;
        Mod::get()->setSavedValue("last-filter", m_fields->query);
        auto first = m_searchObject->getPageObject(0);
        loadPage(first);
    }
    void onNameFilter(CCObject*) {
        Ref<RecentNameBrowser> self = this;
        auto popup = NameFilterPopup::create(m_fields->query, [self](std::string query) { self->applyFilter(std::move(query)); });
        if (popup) popup->show();
    }
    void onStop(CCObject*) { stopScan(); }

    bool init(GJSearchObject* object) {
        if (recentLevels(object))
            m_fields->query = Mod::get()->getSavedValue<std::string>("last-filter", "");
        if (!LevelBrowserLayer::init(object)) return false;
        if (!recentLevels(object)) return true;
        auto menu = CCMenu::create(); menu->setPosition({0, 0}); menu->setID("filter-menu"_spr);
        addChild(menu, 30);
        auto win = CCDirector::get()->getWinSize();
        auto sprite = ButtonSprite::create("Name filter"); sprite->setScale(.5f);
        auto button = CCMenuItemSpriteExtra::create(sprite, this, menu_selector(RecentNameBrowser::onNameFilter));
        button->setPosition({win.width / 2.f - 26.f, 18.f}); menu->addChild(button);
        auto stopSprite = ButtonSprite::create("Stop", "goldFont.fnt", "GJ_button_06.png", .7f); stopSprite->setScale(.5f);
        auto stop = CCMenuItemSpriteExtra::create(stopSprite, this, menu_selector(RecentNameBrowser::onStop));
        stop->setPosition({win.width / 2.f + 76.f, 18.f}); menu->addChild(stop);
        m_fields->stop = stop; showStop();
        return true;
    }
    void onEnter() { m_fields->exited = false; LevelBrowserLayer::onEnter(); }
    void onExit() { m_fields->exited = true; stopScan(); LevelBrowserLayer::onExit(); }
    void onNextPage(CCObject* sender) { m_fields->direction = 1; LevelBrowserLayer::onNextPage(sender); }
    void onPrevPage(CCObject* sender) { m_fields->direction = -1; LevelBrowserLayer::onPrevPage(sender); }
    void loadPage(GJSearchObject* object) {
        stopScan(); m_fields->remaining = 20;
        m_fields->scanning = recentLevels(object) && !m_fields->query.empty();
        showStop();
        LevelBrowserLayer::loadPage(object);
    }
    void scanNext(float) {
        if (m_fields->exited || !m_fields->scanning || !m_fields->pending) return;
        Ref<GJSearchObject> next = m_fields->pending; m_fields->pending = nullptr;
        LevelBrowserLayer::loadPage(next.data());
    }
    void loadLevelsFinished(CCArray* levels, char const* key, int type) {
        if (!filtered() || m_fields->exited || (key && std::string(key) != m_searchObject->getKey())) {
            LevelBrowserLayer::loadLevelsFinished(levels, key, type); return;
        }
        auto matches = CCArray::create();
        auto query = fold(m_fields->query);
        if (levels) for (auto level : CCArrayExt<GJGameLevel*>(levels))
            if (fold(level->m_levelName).find(query) != std::string::npos) matches->addObject(level);
        unsigned rawCount = levels ? levels->count() : 0;
        LevelBrowserLayer::loadLevelsFinished(matches, key, type);
        if (m_countText) {
            auto name = m_fields->query.substr(0, 16);
            m_countText->setString(fmt::format("{}: {} matches | Recent page {}", name, matches->count(), m_searchObject->m_page + 1).c_str());
        }
        if (m_leftArrow) m_leftArrow->setVisible(m_searchObject->m_page > 0);
        if (m_rightArrow) m_rightArrow->setVisible(rawCount > 0);
        int nextPage = m_searchObject->m_page + m_fields->direction;
        if (matches->count() == 0 && rawCount > 0 && m_fields->scanning && --m_fields->remaining > 0 && nextPage >= 0) {
            m_fields->pending = m_searchObject->getPageObject(nextPage);
            scheduleOnce(schedule_selector(RecentNameBrowser::scanNext), .5f);
        } else {
            bool exhausted = m_fields->scanning && rawCount > 0 && matches->count() == 0 && m_fields->remaining == 0;
            stopScan();
            if (exhausted) Notification::create("No matches yet. Use the page arrows to continue.", NotificationIcon::Info)->show();
        }
    }
    void loadLevelsFailed(char const* key, int type) {
        stopScan(); LevelBrowserLayer::loadLevelsFailed(key, type);
    }
};
