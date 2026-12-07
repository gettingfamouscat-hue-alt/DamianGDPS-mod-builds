#pragma once
#include <Geode/Geode.hpp>

namespace GoldenCoin {
// True only on Damian GDPS, where the custom reward API is supported.
// The editor tab and cosmetic coins are available everywhere.
bool isOnGdps();
std::string serverBaseUrl();
int accountID();
}
