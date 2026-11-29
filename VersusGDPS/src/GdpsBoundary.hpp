#pragma once
#include <string>
#include <string_view>
namespace versus::boundary {
inline std::string canonical(std::string value) {
    while(!value.empty()&&value.back()=='/')value.pop_back();
    if(!(value.starts_with("http://")||value.starts_with("https://"))||value.find_first_of("?#")!=std::string::npos)return {};
    auto start=value.find("://")+3;auto end=value.find('/',start);auto host=value.substr(start,end-start);
    if(host=="boomlings.com"||host=="www.boomlings.com")return {};
    if(value=="http://gdps.local"||value=="http://localhost/gdps"||value=="http://127.0.0.1/gdps")return "http://192.168.0.143/gdps";
    return value;
}
inline bool same(std::string expected,std::string actual) {
    auto a=canonical(std::move(expected));return !a.empty()&&a==canonical(std::move(actual));
}
}
