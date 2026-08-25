/* =====================================================
   ROBO SHACK JAVASCRIPT
===================================================== */


/* =====================================================
   CART
===================================================== */

let cartCount = parseInt(
    localStorage.getItem("cartCount")
) || 0;


const cartCountElement =
    document.getElementById("cartCount");


function updateCartCount() {

    cartCountElement.textContent =
        cartCount;

}


updateCartCount();


/* =====================================================
   PRODUCT BUTTONS
===================================================== */

const productButtons =
    document.querySelectorAll(".product-btn");


productButtons.forEach(button => {

    button.addEventListener("click", function () {

        const productName =
            this.dataset.product;

        /*
         * Here you can later change this to:
         *
         * product-details.php?id=PRODUCT_ID
         *
         * when PHP backend is connected.
         */

        const encodedName =
            encodeURIComponent(productName);

        window.location.href =
            "product-details.php?name=" +
            encodedName;

    });

});


/* =====================================================
   SEARCH
===================================================== */

const searchInput =
    document.getElementById("searchInput");


const searchBtn =
    document.getElementById("searchBtn");


const productGrid =
    document.getElementById("productGrid");


const products =
    document.querySelectorAll(".product-card");


function searchProducts() {

    const searchText =
        searchInput.value
            .toLowerCase()
            .trim();


    let found = false;


    products.forEach(product => {

        const productName =
            product.dataset.name.toLowerCase();


        if (
            productName.includes(searchText)
            ||
            searchText === ""
        ) {

            product.style.display =
                "block";

            found = true;

        } else {

            product.style.display =
                "none";

        }

    });


    const oldMessage =
        document.querySelector(".no-results");


    if (oldMessage) {

        oldMessage.remove();

    }


    if (!found) {

        const message =
            document.createElement("div");

        message.className =
            "no-results";

        message.innerHTML = `
            <h3>No products found</h3>
            <p>Try another product name.</p>
        `;

        productGrid.appendChild(message);

    }

}


searchBtn.addEventListener(
    "click",
    searchProducts
);


searchInput.addEventListener(
    "keyup",
    function(event) {

        if (event.key === "Enter") {

            searchProducts();

        }

    }
);


/* =====================================================
   DARK / LIGHT MODE
===================================================== */

const themeToggle =
    document.getElementById("themeToggle");


const themeText =
    document.getElementById("themeText");


const savedTheme =
    localStorage.getItem("theme");


if (savedTheme === "dark") {

    document.body.classList.add(
        "dark-mode"
    );

    themeText.textContent =
        "Light";

    themeToggle.innerHTML =
        "☀️ <span id='themeText'>Light</span>";

}


themeToggle.addEventListener(
    "click",
    function() {

        document.body.classList.toggle(
            "dark-mode"
        );


        const isDark =
            document.body.classList.contains(
                "dark-mode"
            );


        if (isDark) {

            localStorage.setItem(
                "theme",
                "dark"
            );

            themeToggle.innerHTML =
                "☀️ <span id='themeText'>Light</span>";

        } else {

            localStorage.setItem(
                "theme",
                "light"
            );

            themeToggle.innerHTML =
                "🌙 <span id='themeText'>Dark</span>";

        }

    }
);


/* =====================================================
   MOBILE MENU
===================================================== */

const mobileMenuBtn =
    document.getElementById(
        "mobileMenuBtn"
    );


const navLinks =
    document.getElementById(
        "navLinks"
    );


mobileMenuBtn.addEventListener(
    "click",
    function() {

        navLinks.classList.toggle(
            "show"
        );

    }
);


/* =====================================================
   SCROLL ANIMATION
===================================================== */

const animatedElements =
    document.querySelectorAll(
        ".product-card, .info-card"
    );


const observer =
    new IntersectionObserver(
        entries => {

            entries.forEach(entry => {

                if (entry.isIntersecting) {

                    entry.target.style.opacity =
                        "1";

                    entry.target.style.transform =
                        "translateY(0)";

                }

            });

        },
        {
            threshold: 0.15
        }
    );


animatedElements.forEach(element => {

    element.style.opacity = "0";

    element.style.transform =
        "translateY(30px)";

    element.style.transition =
        "all 0.6s ease";

    observer.observe(element);

});


/* =====================================================
   CART BUTTON DEMO
===================================================== */

document.addEventListener(
    "click",
    function(event) {

        if (
            event.target.classList.contains(
                "add-cart"
            )
        ) {

            cartCount++;

            localStorage.setItem(
                "cartCount",
                cartCount
            );

            updateCartCount();

        }

    }
);