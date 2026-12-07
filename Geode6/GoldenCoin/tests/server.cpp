#include "../src/utils/RewardServer.hpp"
#include "../src/utils/OfficialCoinData.hpp"
#include <cassert>
#include <iostream>

int main() {
    using GoldenCoin::isRewardServer;
    assert(isRewardServer("https://204.168.203.27/gdps/database"));
    assert(isRewardServer("http://GDPS.LOCAL:80/database"));
    assert(!isRewardServer("https://www.boomlings.com/database"));
    assert(!isRewardServer("https://another-gdps.example/database"));
    assert(!isRewardServer("https://204.168.203.27.example/database"));
    assert(!isRewardServer("https://204.168.203.27@another-gdps.example/database"));
    assert(!isRewardServer(""));
    // Cosmetic conversion keeps coins and unrelated objects, removing reward
    // and pickup flags from the serialized gold object only.
    std::string original = "kA,1;1,142,2,90,3,30,12,3,381,1;1,40,2,120,3,30;1,1329,2,150,3,30;";
    auto converted = GoldenCoin::officialCoinData(original);
    assert(converted.find("1,142,2,90,3,30") != std::string::npos);
    assert(converted.find("381,1") == std::string::npos);
    assert(converted.find("1,40,2,120,3,30;") != std::string::npos);
    assert(converted.find("1,1329,2,150,3,30;") != std::string::npos);
    assert(GoldenCoin::officialCoinData(converted) == converted);
    std::cout << "PASS: server isolation and cosmetic coin save data\n";
}
