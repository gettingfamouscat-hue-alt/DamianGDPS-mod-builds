#include <Geode/Geode.hpp>
#include <Geode/modify/LevelPage.hpp>
#include "Rewards.hpp"

using namespace geode::prelude;

namespace {
bool supported(GJGameLevel* level) {
    return level && uncomplete::supported(level->m_levelID.value(),
        level->m_levelType == GJLevelType::Main, level->isPlatformer());
}
}

class $modify(UncompleteLevelPage, LevelPage) {
    struct Fields {
        Ref<CCMenu> menu;
    };

    void refreshUncompleteButton() {
        if (!m_fields->menu) return;
        bool completed = supported(m_level) &&
            (GameStatsManager::get()->hasCompletedMainLevel(m_level->m_levelID.value())
             || m_level->m_normalPercent.value() == 100);
        m_fields->menu->setVisible(completed);
    }

    bool init(GJGameLevel* level) {
        if (!LevelPage::init(level)) return false;
        auto menu = CCMenu::create();
        menu->setID("uncomplete-menu"_spr);
        menu->setPosition({0.f, 0.f});
        auto sprite = ButtonSprite::create("Uncomplete", "goldFont.fnt", "GJ_button_06.png", 0.6f);
        sprite->setScale(0.65f);
        auto button = CCMenuItemSpriteExtra::create(sprite, this,
            menu_selector(UncompleteLevelPage::onUncomplete));
        button->setID("uncomplete-button"_spr);
        auto size = CCDirector::get()->getWinSize();
        button->setPosition({size.width / 2.f, 32.f});
        menu->addChild(button);
        addChild(menu, 20);
        m_fields->menu = menu;
        refreshUncompleteButton();
        return true;
    }

    void updateDynamicPage(GJGameLevel* level) {
        LevelPage::updateDynamicPage(level);
        refreshUncompleteButton();
    }

    void onUncomplete(CCObject*) {
        if (!supported(m_level)) return;
        Ref<GJGameLevel> level = m_level;
        Ref<UncompleteLevelPage> page = this;
        createQuickPopup("Uncomplete level?",
            "Reset this level's <cy>normal completion</c> and remove its earned <cy>stars</c> "
            "and <cy>demon credit</c>? Practice progress, coins and attempts stay.",
            "Cancel", "Uncomplete", [page, level](FLAlertLayer*, bool confirmed) {
                if (!confirmed || page->m_level != level.data() || !supported(level.data())) return;
                auto stats = GameStatsManager::get();
                bool completed = stats->hasCompletedMainLevel(level->m_levelID.value());
                bool stars = stats->hasCompletedStarLevel(level.data());
                bool demon = stats->hasCompletedDemonLevel(level.data());
                if (!completed && level->m_normalPercent.value() != 100) return;

                auto totals = uncomplete::remaining({stats->getStat("6"), stats->getStat("5"),
                    stats->getStat("3"), stats->getStat("42")}, completed, stars, demon, level->m_stars.value());
                stats->uncompleteLevel(level.data());
                stats->setStat("6", totals.stars);
                stats->setStat("5", totals.demons);
                stats->setStat("3", totals.levels);
                stats->setStat("42", totals.insanes);
                level->m_normalPercent = 0;
                level->m_newNormalPercent2 = 0;
                page->updateDynamicPage(level.data());
                AppDelegate::get()->trySaveGame(true);
                if (GJAccountManager::get()->m_accountID > 0) {
                    GameLevelManager::get()->updateUserScore();
                }
                Notification::create("Level uncompleted", NotificationIcon::Success)->show();
            });
    }
};
