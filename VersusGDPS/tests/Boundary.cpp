#include "../src/GdpsBoundary.hpp"
#include <cassert>
int main(){using versus::boundary::same;
for(auto alias:{"http://gdps.local","http://127.0.0.1/gdps/","http://localhost/gdps","http://192.168.0.143/gdps/"})assert(same("http://192.168.0.143/gdps",alias));
for(auto other:{"https://www.boomlings.com/database/","http://gdps.local.evil.example","http://another.example/gdps","file:///gdps","http://gdps.local?server=foreign"})assert(!same("http://192.168.0.143/gdps",other));
assert(!same("https://www.boomlings.com/database","https://www.boomlings.com/database"));
using versus::boundary::requestBase;
assert(requestBase("http://192.168.0.143/gdps", "http://gdps.local/") == "http://127.0.0.1/gdps");
assert(requestBase("http://192.168.0.143/gdps", "http://127.0.0.1/gdps/") == "http://127.0.0.1/gdps");
assert(requestBase("https://204.168.203.27/gdps", "https://204.168.203.27/gdps/") == "https://204.168.203.27/gdps");
assert(requestBase("http://192.168.0.143/gdps", "https://www.boomlings.com/database/") == "http://192.168.0.143/gdps");
assert(same(" https://204.168.203.27/gdps  ", "https://204.168.203.27/gdps/\n"));
assert(requestBase(" https://204.168.203.27/gdps  ", "https://204.168.203.27/gdps/\n") == "https://204.168.203.27/gdps");
assert(!same("  ", "  "));
assert(!same(" https://204.168.203.27/gdps ", "https://www.boomlings.com/database/"));
assert(same("http://192.168.0.143/gdps", "https://204.168.203.27/gdps"));
assert(requestBase("http://192.168.0.143/gdps", "https://204.168.203.27/gdps") == "https://204.168.203.27/gdps");
assert(!same("https://204.168.203.27/gdps", "https://another.example/gdps"));
for (auto alias : {"http://gdps.local", "http://localhost/gdps", "http://127.0.0.1/gdps", "http://192.168.0.143/gdps"}) {
    assert(requestBase("https://204.168.203.27/gdps/", alias) == "https://204.168.203.27/gdps");
    assert(requestBase(alias, alias, false) == "https://204.168.203.27/gdps");
    assert(!same(requestBase(alias, alias, false), "https://another.example/gdps"));
}
assert(requestBase("https://another.example/gdps", "https://another.example/gdps", false) == "https://another.example/gdps");
}
