#include <Geode/Geode.hpp>
#include <Geode/modify/GauntletSelectLayer.hpp>
#include "../utils/Utils.hpp"

using namespace geode::prelude;

class $modify(GdpsGauntletSelectLayer, GauntletSelectLayer) {
    bool hasSinglePage() {
        return Utils::isOnGdps() && m_scrollLayer && m_scrollLayer->m_pages
            && m_scrollLayer->m_pages->count() == 1;
    }

    void setupGauntlets() {
        GauntletSelectLayer::setupGauntlets();
        if (!hasSinglePage()) return;

        // Looping moves the only page to the opposite edge of the gallery.
        auto scroll = m_scrollLayer;
        scroll->m_looped = false;
        scroll->m_touchDisabled = true;
        scroll->updatePages();
        scroll->instantMoveToPage(0);
        if (m_leftButton) m_leftButton->setVisible(false);
        if (m_rightButton) m_rightButton->setVisible(false);
        log::info("Kept the single GDPS gauntlet page centered");
    }

    void goToPage(int page, bool instant) {
        GauntletSelectLayer::goToPage(hasSinglePage() ? 0 : page, instant);
    }
};
