#include "../src/Rewards.hpp"
#include <cassert>

int main() {
    using namespace uncomplete;
    assert(supported(1, true, false) && supported(22, true, false));
    assert(!supported(14, false, false)); // An online level with a matching ID.
    assert(!supported(5001, true, true)); // The Tower.
    assert(!supported(3001, true, false)); // The Challenge.
    auto clubstep = remaining({100, 3, 22, 4}, true, true, true, 14);
    assert(clubstep.stars == 86 && clubstep.demons == 2 && clubstep.levels == 21);
    auto deadlocked = remaining({100, 3, 22, 4}, true, true, true, 15);
    assert(deadlocked.stars == 85 && deadlocked.demons == 2);
    auto repeat = remaining(clubstep, false, false, false, 14);
    assert(repeat.stars == clubstep.stars && repeat.demons == clubstep.demons && repeat.levels == clubstep.levels);
    auto insane = remaining({100, 3, 22, 4}, true, true, false, 9);
    assert(insane.stars == 91 && insane.demons == 3 && insane.insanes == 3);
    auto partial = remaining({100, 3, 22, 4}, false, false, false, 10);
    assert(partial.stars == 100 && partial.demons == 3 && partial.levels == 22);
    auto inconsistent = remaining({2, 0, 0, 0}, true, true, true, 15);
    assert(inconsistent.stars == 0 && inconsistent.demons == 0 && inconsistent.levels == 0);
}
