#pragma once
#include <string>
#include <string_view>
namespace versus::boundary {
inline std::string trim(std::string value) {
    auto first = value.find_first_not_of(" \t\r\n");
    if (first == std::string::npos) return {};
    auto last = value.find_last_not_of(" \t\r\n");
    return value.substr(first, last - first + 1);
}
inline std::string canonical(std::string value) {
    value = trim(std::move(value));
    while(!value.empty()&&value.back()=='/')value.pop_back();
    if(!(value.starts_with("http://")||value.starts_with("https://"))||value.find_first_of("?#")!=std::string::npos)return {};
    auto start=value.find("://")+3;auto end=value.find('/',start);auto host=value.substr(start,end-start);
    if(host=="boomlings.com"||host=="www.boomlings.com")return {};
    if(value=="http://gdps.local"||value=="http://localhost/gdps"||value=="http://127.0.0.1/gdps"||value=="https://204.168.203.27/gdps")return "http://192.168.0.143/gdps";
    return value;
}
inline bool same(std::string expected,std::string actual) {
    auto a=canonical(std::move(expected));return !a.empty()&&a==canonical(std::move(actual));
}
inline std::string requestBase(std::string configured, std::string selected, bool localBackend = true) {
    // A remote client must not turn the Windows development server's alias
    // into its own loopback address. An explicit public address stays public.
    configured = trim(std::move(configured));
    selected = trim(std::move(selected));
    while (!configured.empty() && configured.back() == '/') configured.pop_back();
    constexpr auto permanent = "https://204.168.203.27/gdps";
    if (configured == permanent || (!localBackend && same(configured, permanent))) return permanent;
    if (!same(configured, selected)) return configured;
    while (!selected.empty() && selected.back() == '/') selected.pop_back();
    if (selected == "http://gdps.local" || selected == "http://localhost/gdps")
        return "http://127.0.0.1/gdps";
    return selected;
}
}
