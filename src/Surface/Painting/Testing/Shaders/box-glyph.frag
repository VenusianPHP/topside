#version 450

/* A glyph that is a rectangle: left, top, right and bottom in units, the last two measured up from the foot. */

layout(std140, set = 0, binding = 0) uniform Glyphs {
    vec4 viewport;
    vec4 linear;
    vec4 origin;
    vec4 color;
} glyphs;

layout(set = 0, binding = 1) uniform usampler2D page;

layout(location = 0) in vec2 at;
layout(location = 1) flat in uvec2 shape;
layout(location = 0) out vec4 out_color;

void main() {
    vec4 box = vec4(texelFetch(page, ivec2(int(shape.x % 4u), int(shape.x / 4u)), 0));
    float up = -at.y;
    bool inside = at.x >= box.x && at.x < box.z && up < box.y && up >= box.w;

    out_color = inside ? glyphs.color : vec4(0.0);
}
