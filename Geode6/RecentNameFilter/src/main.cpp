#include <Geode/Geode.hpp>
#include <Geode/modify/LevelBrowserLayer.hpp>
#include <Geode/ui/TextInput.hpp>
#include <functional>
#include <unordered_map>
#include <chrono>
#include "Results.hpp"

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
        auto note = CCLabelBMFont::create("Collects matches from later Recent pages", "chatFont.fnt");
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
        std::string query, requestKey;
        NameResults results;
        std::unordered_map<int, Ref<GJGameLevel>> levels;
        std::vector<std::string> keys;
        Ref<GJSearchObject> source;
        Ref<CCMenuItemSpriteExtra> stop;
        int nextRawPage = 0;
        int remaining = 50;
        int renderedPage = -1, renderedCount = 0;
        double lastNetworkRequest = 0;
        bool busy = false, exited = false, recent = false;
    };
    bool filtered() { return m_fields->recent && !m_fields->query.empty(); }
    void showStop() { if (m_fields->stop) m_fields->stop->setVisible(m_fields->busy); }
    void setSearch(GJSearchObject* object) {
        if (m_searchObject == object) return;
        CC_SAFE_RETAIN(object); CC_SAFE_RELEASE(m_searchObject); m_searchObject = object;
    }
    void cancelScan() {
        unschedule(schedule_selector(RecentNameBrowser::fetchNext));
        m_fields->busy = false; showStop();
    }
    void status() {
        if (m_countText) m_countText->setString(fmt::format("{} matches{}{}", m_fields->results.ids.size(),
            m_fields->busy ? " | checking older levels" : "", m_fields->results.more && !m_fields->busy ? " | Next loads older" : "").c_str());
        if (m_pageText) m_pageText->setString(std::to_string(m_fields->results.page + 1).c_str());
        if (m_pageBtn) m_pageBtn->setEnabled(false);
        if (m_lastBtn) m_lastBtn->setVisible(false);
        if (m_leftArrow) m_leftArrow->setVisible(m_fields->results.page > 0 && !m_fields->busy);
        if (m_rightArrow) m_rightArrow->setVisible(m_fields->results.canNext() && !m_fields->busy);
        if (m_cancelSearchBtn) m_cancelSearchBtn->setVisible(false);
        if (m_circle) m_circle->setVisible(m_fields->busy && static_cast<int>(m_fields->results.ids.size()) <= m_fields->results.page * NameResults::pageSize);
        showStop();
    }
    void display(bool preserveScroll = false) {
        if (m_fields->exited || !m_searchObject) return;
        auto& results = m_fields->results; results.clamp();
        bool restore = preserveScroll && m_fields->renderedCount > 0 && m_fields->renderedPage == results.page;
        float oldY = 0.f, oldHeight = 0.f;
        if (restore && m_list && m_list->m_listView && m_list->m_listView->m_tableView) {
            auto content = m_list->m_listView->m_tableView->m_contentLayer;
            if (content) { oldY = content->getPositionY(); oldHeight = content->getContentSize().height; }
            else restore = false;
        } else restore = false;
        auto page = CCArray::create();
        int start = results.page * NameResults::pageSize;
        int end = std::min(start + NameResults::pageSize, static_cast<int>(results.ids.size()));
        for (int i = start; i < end; ++i) page->addObject(m_fields->levels.at(results.ids[i]).data());
        // Render once per result page, rather than displaying each raw Recent page.
        auto key = std::string(m_searchObject->getKey());
        LevelBrowserLayer::loadLevelsFinished(page, key.c_str(), 0);
        m_itemCount = static_cast<int>(results.ids.size());
        m_pageStartIdx = start; m_pageEndIdx = end;
        if (restore && m_list && m_list->m_listView && m_list->m_listView->m_tableView) {
            auto table = m_list->m_listView->m_tableView;
            if (auto content = table->m_contentLayer) {
                auto low = table->getMinY(), high = table->getMaxY();
                content->setPositionY(std::clamp(oldY + oldHeight - content->getContentSize().height,
                    std::min(low, high), std::max(low, high)));
            }
        }
        m_fields->renderedPage = results.page; m_fields->renderedCount = end - start;
        status();
    }
    void startScan(bool reset) {
        cancelScan();
        if (reset) { m_fields->results = {}; m_fields->levels.clear(); m_fields->nextRawPage = 0; }
        if (!m_fields->results.needsMore()) { display(); return; }
        m_fields->remaining = 50; m_fields->busy = true;
        if (m_circle) m_circle->setVisible(true);
        if (reset || m_fields->renderedPage != m_fields->results.page) display();
        status();
        fetchNext(0.f);
    }
    void fetchNext(float) {
        if (!filtered() || !m_fields->busy || m_fields->exited || !m_fields->source) return;
        Ref<GJSearchObject> request = m_fields->source->getPageObject(m_fields->nextRawPage);
        setSearch(request.data());
        m_fields->requestKey = request->getKey();
        m_fields->keys.push_back(m_fields->requestKey);
        auto manager = GameLevelManager::get();
        manager->m_levelManagerDelegate = this;
        if (auto cached = manager->getStoredOnlineLevels(m_fields->requestKey.c_str())) {
            loadLevelsFinished(cached, m_fields->requestKey.c_str(), 0);
        } else {
            double now = std::chrono::duration<double>(std::chrono::steady_clock::now().time_since_epoch()).count();
            double wait = .51 - (now - m_fields->lastNetworkRequest);
            if (wait > 0) { scheduleOnce(schedule_selector(RecentNameBrowser::fetchNext), static_cast<float>(wait)); return; }
            m_fields->lastNetworkRequest = now;
            manager->getOnlineLevels(request.data());
        }
    }
    void applyFilter(std::string query) {
        if (m_fields->exited || !m_fields->recent || !m_searchObject) return;
        cancelScan(); m_fields->query = std::move(query);
        Mod::get()->setSavedValue("last-filter", m_fields->query);
        if (filtered()) startScan(true);
        else {
            if (m_pageBtn) m_pageBtn->setEnabled(true);
            auto object = m_fields->source->getPageObject(0);
            LevelBrowserLayer::loadPage(object);
        }
    }
    void onNameFilter(CCObject*) {
        Ref<RecentNameBrowser> self = this;
        auto popup = NameFilterPopup::create(m_fields->query, [self](std::string query) { self->applyFilter(std::move(query)); });
        if (popup) popup->show();
    }
    void onStop(CCObject*) { cancelScan(); display(true); }
    bool init(GJSearchObject* object) {
        m_fields->recent = recentLevels(object);
        if (m_fields->recent) {
            m_fields->source = object->getPageObject(0);
            m_fields->query = Mod::get()->getSavedValue<std::string>("last-filter", "");
        }
        if (!LevelBrowserLayer::init(object)) return false;
        if (!m_fields->recent) return true;
        auto menu = CCMenu::create(); menu->setPosition({0, 0}); menu->setID("filter-menu"_spr); addChild(menu, 30);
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
    void onEnter() { m_fields->exited = false; LevelBrowserLayer::onEnter(); if (filtered()) status(); }
    void onExit() { m_fields->exited = true; cancelScan(); LevelBrowserLayer::onExit(); }
    void onNextPage(CCObject* sender) {
        if (!filtered()) { LevelBrowserLayer::onNextPage(sender); return; }
        if (m_fields->busy) return;
        m_fields->results.next(); startScan(false);
    }
    void onPrevPage(CCObject* sender) {
        if (!filtered()) { LevelBrowserLayer::onPrevPage(sender); return; }
        if (m_fields->busy) return;
        m_fields->results.previous(); display();
    }
    void onRefresh(CCObject* sender) {
        if (!filtered()) { LevelBrowserLayer::onRefresh(sender); return; }
        auto manager = GameLevelManager::get();
        for (auto const& key : m_fields->keys) manager->m_storedLevels->removeObjectForKey(key);
        m_fields->keys.clear(); startScan(true);
    }
    void loadPage(GJSearchObject* object) {
        if (!filtered() || !recentLevels(object)) { LevelBrowserLayer::loadPage(object); return; }
        m_fields->source = object->getPageObject(0);
        setSearch(object); startScan(true);
    }
    void setupPageInfo(std::string info, char const* key) {
        if (!filtered()) LevelBrowserLayer::setupPageInfo(std::move(info), key);
    }
    void loadLevelsFinished(CCArray* levels, char const* key, int type) {
        if (!filtered()) { LevelBrowserLayer::loadLevelsFinished(levels, key, type); return; }
        if (m_fields->exited || !m_fields->busy || !key || m_fields->requestKey != key) return;
        auto query = fold(m_fields->query);
        auto previousCount = m_fields->results.ids.size();
        if (levels) for (auto level : CCArrayExt<GJGameLevel*>(levels)) {
            if (fold(level->m_levelName).find(query) == std::string::npos) continue;
            int id = level->m_levelID.value();
            if (m_fields->results.add(id)) m_fields->levels.emplace(id, level);
        }
        unsigned rawCount = levels ? levels->count() : 0;
        ++m_fields->nextRawPage; --m_fields->remaining;
        m_fields->results.more = rawCount >= 10;
        if (m_fields->results.ids.size() != previousCount) display(true);
        if (m_fields->results.needsMore() && m_fields->remaining > 0) {
            status(); scheduleOnce(schedule_selector(RecentNameBrowser::fetchNext), 0.f);
        } else {
            bool partial = m_fields->results.needsMore();
            cancelScan();
            if (m_fields->results.ids.size() != previousCount) status(); else display(true);
            if (partial) Notification::create("Next continues checking older Recent levels.", NotificationIcon::Info)->show();
        }
    }
    void loadLevelsFailed(char const* key, int type) {
        if (!filtered()) { LevelBrowserLayer::loadLevelsFailed(key, type); return; }
        if (!m_fields->busy || !key || m_fields->requestKey != key) return;
        cancelScan(); display(true);
        Notification::create("Could not load older levels. Next retries.", NotificationIcon::Error)->show();
    }
};
