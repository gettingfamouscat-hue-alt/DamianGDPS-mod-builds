#pragma once
#include <algorithm>
#include <cctype>
#include <string>
#include <string_view>

namespace GoldenCoin {
// Reward endpoints belong to Damian GDPS. Other servers use cosmetic coins.
inline bool isRewardServer(std::string_view url) {
    auto scheme = url.find("://");
    if (scheme == std::string_view::npos) return false;
    auto authority = url.substr(scheme + 3);
    auto end = authority.find_first_of("/?#");
    authority = authority.substr(0, end);
    if (authority.find('@') != std::string_view::npos) return false;
    auto host = std::string(authority.substr(0, authority.find(':')));
    std::transform(host.begin(), host.end(), host.begin(),
        [](unsigned char c) { return static_cast<char>(std::tolower(c)); });
    return host == "204.168.203.27" || host == "gdps.local"
        || host == "localhost" || host == "127.0.0.1"
        || host == "192.168.0.143";
}
}
