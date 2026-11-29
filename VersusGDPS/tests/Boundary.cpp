#include "../src/GdpsBoundary.hpp"
#include <cassert>
int main(){using versus::boundary::same;
for(auto alias:{"http://gdps.local","http://127.0.0.1/gdps/","http://localhost/gdps","http://192.168.0.143/gdps/"})assert(same("http://192.168.0.143/gdps",alias));
for(auto other:{"https://www.boomlings.com/database/","http://gdps.local.evil.example","http://another.example/gdps","file:///gdps","http://gdps.local?server=foreign"})assert(!same("http://192.168.0.143/gdps",other));
assert(!same("https://www.boomlings.com/database","https://www.boomlings.com/database"));
}
