#include "Utils.hpp"
#include <km7dev.server_api/ServerAPIEvents.hpp>
#include <algorithm>
#include <cctype>

using namespace geode::prelude;

std::string Utils::serverBaseUrl() {
    std::string url;
    // A saved override must not route this account's permissions to an old
    // server after GDPS Switcher changes the active connection.
    if (Loader::get()->isModLoaded("km7dev.server_api")) {
        url = ServerAPIEvents::getCurrentServer().url;
        if (url.empty() || url == "NONE_REGISTERED") url = ServerAPIEvents::getBaseUrl();
    }
    if (url.empty() || url == "NONE_REGISTERED")
        url = Mod::get()->getSettingValue<std::string>("server-url");
    while (!url.empty() && url.back() == '/') url.pop_back();
    if (url.ends_with("/database")) url.resize(url.size() - 9);
    // The local vhost and the loopback /gdps path serve the same database.
    // Use the latter for native HTTP clients that cannot resolve .local names.
    if (url == "http://gdps.local") url = "http://127.0.0.1/gdps";
    return url;
}

bool Utils::isOnGdps() {
    if (Loader::get()->isModLoaded("km7dev.server_api")) {
        std::string url = ServerAPIEvents::getCurrentServer().url;
        if (url.empty() || url == "NONE_REGISTERED") url = ServerAPIEvents::getBaseUrl();
        if (!url.empty() && url != "NONE_REGISTERED") {
            auto scheme = url.find("://");
            auto begin = scheme == std::string::npos ? 0 : scheme + 3;
            auto end = url.find_first_of("/:?#", begin);
            std::string host = url.substr(begin, end - begin);
            std::transform(host.begin(), host.end(), host.begin(),
                [](unsigned char c) { return static_cast<char>(std::tolower(c)); });
            return !(host == "boomlings.com" || host.ends_with(".boomlings.com")
                || host == "geometrydash.com" || host.ends_with(".geometrydash.com"));
        }
    }
    // Patched Mac clients need not register with Server API. Never read an
    // unverified platform-specific memory offset to detect a private server.
    return Mod::get()->getSettingValue<bool>("custom-gdps-mode");
}

bool Utils::isStaffServer() {
    auto url = serverBaseUrl();
    auto scheme = url.find("://");
    if (scheme == std::string::npos) return false;
    auto authority = url.substr(scheme + 3);
    authority.resize(authority.find_first_of("/?#") == std::string::npos
        ? authority.size() : authority.find_first_of("/?#"));
    if (authority.find('@') != std::string::npos) return false;
    auto host = authority.substr(0, authority.find(':'));
    std::transform(host.begin(), host.end(), host.begin(),
        [](unsigned char c) { return static_cast<char>(std::tolower(c)); });
    return host == "gdps.local" || host == "204.168.203.27" || host == "localhost"
        || host == "127.0.0.1" || host == "192.168.0.143";
}
