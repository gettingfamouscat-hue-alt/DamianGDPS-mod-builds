#pragma once
#include <algorithm>

namespace uncomplete {
inline bool supported(int id, bool main, bool platformer) {
    return main && !platformer && id >= 1 && id <= 22;
}

struct Rewards {
    int stars;
    int demons;
    int levels;
    int insanes;
};

inline Rewards remaining(Rewards totals, bool completed, bool starsAwarded,
                         bool demonAwarded, int levelStars) {
    totals.stars = std::max(0, totals.stars - (starsAwarded ? std::max(0, levelStars) : 0));
    totals.demons = std::max(0, totals.demons - (demonAwarded ? 1 : 0));
    totals.levels = std::max(0, totals.levels - (completed ? 1 : 0));
    totals.insanes = std::max(0, totals.insanes - (starsAwarded && (levelStars == 8 || levelStars == 9) ? 1 : 0));
    return totals;
}
}
